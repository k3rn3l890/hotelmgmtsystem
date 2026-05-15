<?php
require_once '../config/config.php';
requireAdmin();

/**
 * Safe database query helper to prevent array offset errors
 */
function safeQuery($sql, $key = null, $default = 0) {
    $result = fetchOne($sql);
    if (!$result) {
        return $default;
    }
    return $key ? ($result[$key] ?? $default) : $result;
}

/**
 * Safe array query helper for multiple results
 */
function safeQueryAll($sql, $default = []) {
    $result = fetchAll($sql);
    return $result ?: $default;
}

// Get all rooms with category information and images (ensure no duplicates)
$rooms = safeQueryAll("
    SELECT DISTINCT r.room_id, r.room_number, r.category_id, r.floor_number, r.room_size, r.bed_type,
           r.has_balcony, r.has_sea_view, r.maintenance_status, r.is_available,
           (SELECT image_url FROM room_images WHERE room_id = r.room_id AND is_primary = 1 LIMIT 1) as primary_image,
           rc.category_name, rc.base_price, rc.max_occupancy,
           (SELECT COUNT(*) FROM bookings b WHERE b.room_id = r.room_id AND b.booking_status IN ('confirmed', 'checked_in')) as active_bookings,
           (SELECT image_url FROM room_images ri WHERE ri.room_id = r.room_id AND ri.is_primary = 1 LIMIT 1) as primary_image,
           (SELECT COUNT(*) FROM room_images ri WHERE ri.room_id = r.room_id) as image_count
    FROM rooms r
    JOIN room_categories rc ON r.category_id = rc.category_id
    ORDER BY r.room_number
", []);

// Debug: Check if we have images in the database
$total_images = safeQuery("SELECT COUNT(*) as count FROM room_images", 'count', 0);
$rooms_with_images = safeQuery("SELECT COUNT(DISTINCT room_id) as count FROM room_images", 'count', 0);

// Get room categories for filter
$categories = safeQueryAll("SELECT * FROM room_categories ORDER BY category_name", []);

// Get actual room distribution by category for accurate filtering
// Handle duplicate category names by adding price differentiation
$room_distribution = [];
$category_name_counts = [];

foreach ($categories as $category) {
    $count = count(array_filter($rooms, function($room) use ($category) {
        return $room['category_id'] == $category['category_id'];
    }));

    $base_name = $category['category_name'];
    $price = $category['base_price'];

    // Check if this category name already exists
    if (!isset($category_name_counts[$base_name])) {
        $category_name_counts[$base_name] = [];
    }
    $category_name_counts[$base_name][] = [
        'category_id' => $category['category_id'],
        'price' => $price,
        'count' => $count
    ];
}

// Create differentiated category names for duplicates
foreach ($category_name_counts as $base_name => $categories_with_same_name) {
    if (count($categories_with_same_name) > 1) {
        // Sort by price to create consistent naming
        usort($categories_with_same_name, function($a, $b) {
            return $a['price'] <=> $b['price'];
        });

        // Add price-based differentiation
        foreach ($categories_with_same_name as $index => $cat_data) {
            if ($base_name === 'Deluxe Room') {
                // Special handling for Deluxe Rooms
                if ($cat_data['price'] <= 250) {
                    $display_name = 'Deluxe Room (Standard)';
                } else {
                    $display_name = 'Deluxe Room (Premium)';
                }
            } else {
                // Generic handling for other duplicates
                $display_name = $base_name . ' ($' . number_format($cat_data['price'], 0) . ')';
            }

            $room_distribution[$display_name] = [
                'category_id' => $cat_data['category_id'],
                'count' => $cat_data['count'],
                'base_price' => $cat_data['price'],
                'original_name' => $base_name
            ];
        }
    } else {
        // Single category with this name
        $cat_data = $categories_with_same_name[0];
        $room_distribution[$base_name] = [
            'category_id' => $cat_data['category_id'],
            'count' => $cat_data['count'],
            'base_price' => $cat_data['price'],
            'original_name' => $base_name
        ];
    }
}

// Check for duplicate room numbers
$room_numbers = array_map(function($room) { return $room['room_number']; }, $rooms);
$duplicate_rooms = array_diff_assoc($room_numbers, array_unique($room_numbers));

// Debug: Check categories and rooms data
$debug_info = [
    'total_categories' => count($categories),
    'total_rooms' => count($rooms),
    'unique_room_numbers' => count(array_unique($room_numbers)),
    'duplicate_rooms' => $duplicate_rooms,
    'categories' => array_map(function($cat) { return ['id' => $cat['category_id'], 'name' => $cat['category_name']]; }, $categories),
    'room_categories' => array_unique(array_map(function($room) { return $room['category_id']; }, $rooms))
];

// Remove any duplicate rooms based on room_number (keep the first occurrence)
$unique_rooms = [];
$seen_room_numbers = [];
$seen_room_ids = [];

foreach ($rooms as $room) {
    // Check for both room_number and room_id duplicates
    $room_number = $room['room_number'];
    $room_id = $room['room_id'];

    if (!in_array($room_number, $seen_room_numbers) && !in_array($room_id, $seen_room_ids)) {
        $unique_rooms[] = $room;
        $seen_room_numbers[] = $room_number;
        $seen_room_ids[] = $room_id;
    }
}

// Additional check: ensure no duplicate room_numbers exist
$final_rooms = [];
$final_room_numbers = [];
foreach ($unique_rooms as $room) {
    if (!in_array($room['room_number'], $final_room_numbers)) {
        $final_rooms[] = $room;
        $final_room_numbers[] = $room['room_number'];
    }
}

$rooms = $final_rooms;

// Automatic cleanup of duplicate rooms in database
if (!empty($duplicate_rooms)) {
    try {
        // Find and remove duplicate room entries (keep the one with lowest room_id)
        $cleanup_sql = "
            DELETE r1 FROM rooms r1
            INNER JOIN rooms r2
            WHERE r1.room_number = r2.room_number
            AND r1.room_id > r2.room_id
        ";
        safeQuery($cleanup_sql);

        // Log the cleanup
        error_log("Automatically cleaned up " . count($duplicate_rooms) . " duplicate rooms");

        // Refresh the page to show clean data
        if (!isset($_GET['cleaned'])) {
            header("Location: rooms.php?cleaned=1");
            exit;
        }
    } catch (Exception $e) {
        error_log("Error cleaning up duplicate rooms: " . $e->getMessage());
    }
}

// Manual cleanup option for admin
if (isset($_GET['manual_cleanup'])) {
    try {
        // More aggressive cleanup - remove all duplicates
        $cleanup_sql = "
            DELETE r1 FROM rooms r1
            INNER JOIN rooms r2
            WHERE r1.room_number = r2.room_number
            AND r1.room_id > r2.room_id
        ";
        safeQuery($cleanup_sql);

        // Also clean up any orphaned data
        $cleanup_images_sql = "
            DELETE ri FROM room_images ri
            LEFT JOIN rooms r ON ri.room_id = r.room_id
            WHERE r.room_id IS NULL
        ";
        safeQuery($cleanup_images_sql);

        // Redirect to refresh the page after cleanup
        header("Location: rooms.php?cleanup_done=1");
        exit;
    } catch (Exception $e) {
        error_log("Error in manual cleanup: " . $e->getMessage());
    }
}

// Get room statistics
$total_rooms = safeQuery("SELECT COUNT(*) as count FROM rooms", 'count', 0);
$available_rooms = safeQuery("SELECT COUNT(*) as count FROM rooms WHERE maintenance_status = 'available'", 'count', 0);
$maintenance_rooms = safeQuery("SELECT COUNT(*) as count FROM rooms WHERE maintenance_status = 'maintenance'", 'count', 0);
$out_of_order_rooms = safeQuery("SELECT COUNT(*) as count FROM rooms WHERE maintenance_status = 'out_of_order'", 'count', 0);
$occupied_rooms = safeQuery("
    SELECT COUNT(DISTINCT r.room_id) as count
    FROM rooms r
    JOIN bookings b ON r.room_id = b.room_id
    WHERE b.booking_status IN ('confirmed', 'checked_in')
", 'count', 0);

// Calculate occupancy rate
$occupancy_rate = $total_rooms > 0 ? ($occupied_rooms / $total_rooms) * 100 : 0;
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Accommodations Management - Hotel Admin</title>

    <!-- Bootstrap CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- Font Awesome -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <!-- AOS Animation Library -->
    <link href="https://unpkg.com/aos@2.3.1/dist/aos.css" rel="stylesheet">
    <!-- Custom CSS -->
    <link rel="stylesheet" href="../assets/css/style.css">

    <style>
        .rooms-header {
            background: linear-gradient(135deg, var(--luxury-gold) 0%, var(--luxury-gold-light) 100%);
            color: var(--luxury-white);
            padding: var(--space-2xl) 0;
            margin-bottom: var(--space-2xl);
            position: relative;
            overflow: hidden;
        }

        .rooms-header::before {
            content: '';
            position: absolute;
            top: -50%;
            left: -50%;
            width: 200%;
            height: 200%;
            background: linear-gradient(45deg, transparent, rgba(255, 255, 255, 0.1), transparent);
            animation: shimmer 3s linear infinite;
        }

        @keyframes shimmer {
            0% { transform: translateX(-100%) translateY(-100%) rotate(45deg); }
            100% { transform: translateX(100%) translateY(100%) rotate(45deg); }
        }

        .rooms-title {
            font-family: var(--font-display);
            font-size: 2.5rem;
            font-weight: 700;
            margin-bottom: var(--space-md);
            position: relative;
            z-index: 2;
        }

        .rooms-subtitle {
            font-size: 1.125rem;
            opacity: 0.9;
            position: relative;
            z-index: 2;
        }

        .stats-overview {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: var(--space-lg);
            margin-bottom: var(--space-2xl);
        }

        .stat-card-premium {
            background: linear-gradient(135deg, var(--luxury-white) 0%, var(--luxury-pearl) 100%);
            border-radius: var(--radius-2xl);
            padding: var(--space-xl);
            box-shadow: var(--shadow-luxury);
            border: 1px solid rgba(212, 175, 55, 0.1);
            text-align: center;
            transition: all var(--transition-luxury);
            position: relative;
            overflow: hidden;
        }

        .stat-card-premium::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            height: 4px;
            border-radius: var(--radius-2xl) var(--radius-2xl) 0 0;
        }

        .stat-card-premium.total::before { background: linear-gradient(90deg, var(--luxury-gold) 0%, var(--luxury-gold-light) 100%); }
        .stat-card-premium.available::before { background: linear-gradient(90deg, #10B981 0%, #34D399 100%); }
        .stat-card-premium.occupied::before { background: linear-gradient(90deg, #3B82F6 0%, #60A5FA 100%); }
        .stat-card-premium.maintenance::before { background: linear-gradient(90deg, #F59E0B 0%, #FBBF24 100%); }
        .stat-card-premium.out-of-order::before { background: linear-gradient(90deg, #EF4444 0%, #F87171 100%); }
        .stat-card-premium.occupancy::before { background: linear-gradient(90deg, #8B5CF6 0%, #A78BFA 100%); }

        .stat-card-premium:hover {
            transform: translateY(-8px);
            box-shadow: var(--shadow-luxury-hover);
        }

        .stat-icon-premium {
            width: 60px;
            height: 60px;
            border-radius: var(--radius-full);
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto var(--space-lg);
            font-size: 1.5rem;
            color: var(--luxury-white);
            box-shadow: var(--shadow-soft);
        }

        .stat-card-premium.total .stat-icon-premium { background: linear-gradient(135deg, var(--luxury-gold) 0%, var(--luxury-gold-light) 100%); }
        .stat-card-premium.available .stat-icon-premium { background: linear-gradient(135deg, #10B981 0%, #34D399 100%); }
        .stat-card-premium.occupied .stat-icon-premium { background: linear-gradient(135deg, #3B82F6 0%, #60A5FA 100%); }
        .stat-card-premium.maintenance .stat-icon-premium { background: linear-gradient(135deg, #F59E0B 0%, #FBBF24 100%); }
        .stat-card-premium.out-of-order .stat-icon-premium { background: linear-gradient(135deg, #EF4444 0%, #F87171 100%); }
        .stat-card-premium.occupancy .stat-icon-premium { background: linear-gradient(135deg, #8B5CF6 0%, #A78BFA 100%); }

        .stat-value-premium {
            font-family: var(--font-display);
            font-size: 2rem;
            font-weight: 700;
            color: var(--luxury-black);
            margin-bottom: var(--space-sm);
        }

        .stat-label-premium {
            font-size: 0.875rem;
            font-weight: 600;
            color: var(--luxury-gray);
            text-transform: uppercase;
            letter-spacing: 0.05em;
        }

        /* Premium Filters Container */
        .premium-filters-container {
            background: linear-gradient(135deg, var(--luxury-white) 0%, rgba(248, 250, 252, 0.8) 100%);
            border-radius: var(--radius-2xl);
            padding: 0;
            box-shadow: var(--shadow-luxury);
            border: 1px solid rgba(212, 175, 55, 0.1);
            overflow: hidden;
            margin-bottom: var(--space-2xl);
        }

        .filters-header {
            background: linear-gradient(135deg, var(--luxury-gold) 0%, var(--luxury-gold-light) 100%);
            padding: var(--space-xl);
            color: var(--luxury-white);
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: var(--space-lg);
        }

        .filters-title {
            font-family: var(--font-display);
            font-size: 1.5rem;
            font-weight: 700;
            margin: 0;
            display: flex;
            align-items: center;
            gap: var(--space-md);
        }

        .filters-actions {
            display: flex;
            gap: var(--space-md);
        }

        .premium-btn {
            display: inline-flex;
            align-items: center;
            gap: var(--space-sm);
            padding: var(--space-md) var(--space-lg);
            border: none;
            border-radius: var(--radius-lg);
            font-weight: 600;
            font-size: 0.875rem;
            text-decoration: none;
            transition: all var(--transition-luxury);
            cursor: pointer;
            text-transform: uppercase;
            letter-spacing: 0.05em;
        }

        .premium-btn.add-room-btn {
            background: linear-gradient(135deg, #10B981 0%, #34D399 100%);
            color: var(--luxury-white);
        }

        .premium-btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 8px 25px rgba(0, 0, 0, 0.2);
        }

        .premium-btn.primary {
            background: linear-gradient(135deg, var(--luxury-gold) 0%, var(--luxury-gold-light) 100%);
            color: var(--luxury-white);
        }

        .premium-btn.secondary {
            background: var(--luxury-white);
            color: var(--luxury-gold);
            border: 1px solid rgba(212, 175, 55, 0.2);
        }

        .premium-btn.secondary:hover {
            background: var(--luxury-cream);
            color: var(--luxury-gold-dark);
            border-color: var(--luxury-gold);
            transform: translateY(-2px);
        }

        /* Professional Dropdown Styling */
        .dropdown-menu {
            border: none;
            box-shadow: 0 10px 25px rgba(0, 0, 0, 0.15);
            border-radius: 12px;
            padding: 0.5rem 0;
            margin-top: 0.5rem;
        }

        .dropdown-item {
            padding: 0.75rem 1.25rem;
            font-weight: 500;
            color: var(--luxury-charcoal);
            transition: all 0.2s ease;
        }

        .dropdown-item:hover {
            background: var(--luxury-cream);
            color: var(--luxury-gold-dark);
        }

        .dropdown-item i {
            width: 20px;
            margin-right: 0.75rem;
        }

        /* Silicon Valley Premium Search Interface */
        .silicon-valley-search {
            margin-bottom: 40px;
        }

        .search-command-center {
            background: linear-gradient(135deg, #ffffff 0%, #f8fafc 100%);
            border: 1px solid rgba(226, 232, 240, 0.8);
            border-radius: 16px;
            padding: 32px;
            box-shadow: 0 1px 3px rgba(0, 0, 0, 0.05), 0 20px 25px -5px rgba(0, 0, 0, 0.04);
            position: relative;
        }

        .search-hero-section {
            display: flex;
            flex-direction: column;
            gap: 20px;
        }

        .search-input-group {
            position: relative;
            display: flex;
            align-items: center;
            background: var(--luxury-white);
            border: 2px solid rgba(226, 232, 240, 1);
            border-radius: 12px;
            padding: 4px;
            transition: all 0.2s ease;
            box-shadow: 0 1px 2px rgba(0, 0, 0, 0.05);
        }

        .search-input-group:focus-within {
            border-color: var(--luxury-gold);
            box-shadow: 0 0 0 4px rgba(212, 175, 55, 0.1), 0 4px 6px -1px rgba(0, 0, 0, 0.1);
        }

        .search-icon-container {
            display: flex;
            align-items: center;
            justify-content: center;
            width: 48px;
            height: 48px;
            color: #9CA3AF;
            font-size: 18px;
        }

        .search-command-input {
            flex: 1;
            border: none;
            outline: none;
            padding: 16px 20px;
            font-size: 16px;
            font-weight: 500;
            color: #111827;
            background: transparent;
            font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
        }

        .search-command-input::placeholder {
            color: #9CA3AF;
            font-weight: 400;
        }

        .search-actions-inline {
            display: flex;
            align-items: center;
            gap: 8px;
            padding-right: 8px;
        }

        .search-filter-toggle,
        .search-export-btn {
            display: flex;
            align-items: center;
            justify-content: center;
            width: 40px;
            height: 40px;
            border: none;
            border-radius: 8px;
            background: rgba(243, 244, 246, 1);
            color: #6B7280;
            cursor: pointer;
            transition: all 0.2s ease;
            font-size: 14px;
        }

        .search-filter-toggle:hover,
        .search-export-btn:hover {
            background: var(--luxury-gold);
            color: var(--luxury-white);
            transform: translateY(-1px);
            box-shadow: 0 4px 8px rgba(212, 175, 55, 0.3);
        }

        .search-meta-bar {
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding-top: 16px;
            border-top: 1px solid rgba(229, 231, 235, 0.5);
        }

        .search-results-count {
            font-size: 14px;
            color: #6B7280;
            font-weight: 500;
        }

        .search-quick-actions {
            display: flex;
            gap: 12px;
        }

        .quick-action-btn {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 10px 20px;
            border: none;
            border-radius: 8px;
            font-size: 14px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.2s ease;
            font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
        }

        .quick-action-btn.primary {
            background: var(--luxury-gold);
            color: var(--luxury-white);
        }

        .quick-action-btn.primary:hover {
            background: #B8941F;
            transform: translateY(-1px);
            box-shadow: 0 4px 12px rgba(212, 175, 55, 0.3);
        }

        /* Simple Filter Panel */
        .simple-filter-panel {
            width: 100%;
            background: var(--luxury-white);
            border: 1px solid rgba(229, 231, 235, 1);
            border-radius: 16px;
            box-shadow: 0 20px 25px -5px rgba(0, 0, 0, 0.1), 0 10px 10px -5px rgba(0, 0, 0, 0.04);
            margin-top: 20px;
            max-height: 0;
            overflow: hidden;
            opacity: 0;
            transform: translateY(-20px);
            transition: all 0.4s cubic-bezier(0.4, 0, 0.2, 1);
            position: relative;
            z-index: 1000;
        }

        .simple-filter-panel.active {
            max-height: 80vh;
            opacity: 1;
            transform: translateY(0);
            overflow-y: auto;
        }

        /* Enhanced scrollbar styling for the filter panel */
        .simple-filter-panel::-webkit-scrollbar {
            width: 8px;
        }

        .simple-filter-panel::-webkit-scrollbar-track {
            background: rgba(243, 244, 246, 0.5);
            border-radius: 4px;
        }

        .simple-filter-panel::-webkit-scrollbar-thumb {
            background: var(--luxury-gold);
            border-radius: 4px;
        }

        .simple-filter-panel::-webkit-scrollbar-thumb:hover {
            background: #B8941F;
        }

        /* Filter Panel Content Layout */
        .filter-panel-content {
            display: flex;
            flex-direction: column;
            min-height: 400px;
            max-height: 80vh;
        }

        .filter-panel-header {
            flex-shrink: 0;
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 24px 28px;
            border-bottom: 1px solid rgba(229, 231, 235, 1);
            background: linear-gradient(135deg, rgba(249, 250, 251, 0.8) 0%, rgba(243, 244, 246, 0.6) 100%);
            border-radius: 16px 16px 0 0;
        }

        .filter-title {
            margin: 0;
            font-size: 1.25rem;
            font-weight: 700;
            color: var(--luxury-charcoal);
            display: flex;
            align-items: center;
            gap: 12px;
        }

        .filter-title i {
            color: var(--luxury-gold);
            font-size: 1.1rem;
        }

        .filter-close-btn {
            display: flex;
            align-items: center;
            justify-content: center;
            width: 36px;
            height: 36px;
            border: none;
            background: transparent;
            border-radius: 10px;
            color: #6B7280;
            cursor: pointer;
            transition: all 0.2s ease;
        }

        .filter-close-btn:hover {
            background: rgba(239, 68, 68, 0.1);
            color: #DC2626;
            transform: scale(1.05);
        }

        .filters-dropdown-content {
            padding: 0;
            background: var(--luxury-white);
            border-radius: 12px;
        }

        .filters-dropdown-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 20px 24px;
            border-bottom: 1px solid rgba(229, 231, 235, 1);
        }

        .dropdown-title {
            font-size: 18px;
            font-weight: 600;
            color: #111827;
            margin: 0;
        }

        .dropdown-close {
            width: 32px;
            height: 32px;
            border: none;
            border-radius: 6px;
            background: rgba(243, 244, 246, 1);
            color: #6B7280;
            cursor: pointer;
            transition: all 0.2s ease;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 14px;
        }

        .dropdown-close:hover {
            background: rgba(239, 68, 68, 0.1);
            color: #DC2626;
        }

        .filters-dropdown-body {
            padding: 24px;
        }

        .filter-columns {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 32px;
        }

        .filter-column-title {
            font-size: 14px;
            font-weight: 600;
            color: #374151;
            margin: 0 0 16px 0;
            text-transform: uppercase;
            letter-spacing: 0.05em;
        }

        .filter-options {
            display: flex;
            flex-direction: column;
            gap: 12px;
        }

        .filter-option {
            display: flex;
            align-items: center;
            gap: 12px;
            padding: 10px 12px;
            border-radius: 8px;
            cursor: pointer;
            transition: all 0.2s ease;
            position: relative;
        }

        .filter-option:hover {
            background: rgba(249, 250, 251, 1);
        }

        .filter-option input[type="radio"] {
            position: absolute;
            opacity: 0;
            cursor: pointer;
        }

        .option-radio {
            width: 16px;
            height: 16px;
            border: 2px solid #D1D5DB;
            border-radius: 50%;
            position: relative;
            transition: all 0.2s ease;
            flex-shrink: 0;
        }

        .filter-option input[type="radio"]:checked + .option-radio {
            border-color: var(--luxury-gold);
            background: var(--luxury-gold);
        }

        .filter-option input[type="radio"]:checked + .option-radio::after {
            content: '';
            position: absolute;
            top: 50%;
            left: 50%;
            transform: translate(-50%, -50%);
            width: 6px;
            height: 6px;
            background: var(--luxury-white);
            border-radius: 50%;
        }

        .status-dot {
            width: 8px;
            height: 8px;
            border-radius: 50%;
            flex-shrink: 0;
        }

        .status-dot.available {
            background: #10B981;
        }

        .status-dot.maintenance {
            background: #F59E0B;
        }

        .status-dot.out-of-order {
            background: #EF4444;
        }

        .option-text {
            flex: 1;
            font-size: 14px;
            font-weight: 500;
            color: #374151;
        }

        .option-count {
            font-size: 12px;
            font-weight: 600;
            color: #6B7280;
            background: rgba(243, 244, 246, 1);
            padding: 2px 8px;
            border-radius: 10px;
            min-width: 20px;
            text-align: center;
        }

        .filters-dropdown-footer {
            padding: 16px 24px;
            border-top: 1px solid rgba(229, 231, 235, 1);
            background: rgba(249, 250, 251, 0.5);
            display: flex;
            gap: 12px;
            justify-content: flex-end;
            border-radius: 0 0 12px 12px;
        }

        .filter-action-btn {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 8px 16px;
            border: none;
            border-radius: 6px;
            font-size: 14px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.2s ease;
            font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
        }

        .filter-action-btn.secondary {
            background: var(--luxury-white);
            color: #6B7280;
            border: 1px solid rgba(229, 231, 235, 1);
        }

        .filter-action-btn.secondary:hover {
            background: rgba(249, 250, 251, 1);
            border-color: rgba(156, 163, 175, 1);
            color: #374151;
        }

        .filter-action-btn.primary {
            background: var(--luxury-gold);
            color: var(--luxury-white);
        }

        .filter-action-btn.primary:hover {
            background: #B8941F;
            transform: translateY(-1px);
            box-shadow: 0 4px 8px rgba(212, 175, 55, 0.3);
        }

        /* Filter Sections Layout */
        .filter-sections-container {
            flex: 1;
            overflow-y: auto;
            padding-bottom: 20px;
        }

        .filter-section {
            padding: 20px 28px;
            border-bottom: 1px solid rgba(229, 231, 235, 0.5);
        }

        .filter-section:last-of-type {
            border-bottom: none;
        }

        /* Active Filters Section - Always Visible */
        .active-filters-section {
            flex-shrink: 0;
            padding: 20px 28px;
            background: rgba(249, 250, 251, 0.8);
            border-top: 1px solid rgba(229, 231, 235, 0.5);
            border-radius: 0 0 16px 16px;
            margin-top: auto;
        }

        .filter-section-title {
            font-size: 1rem;
            font-weight: 600;
            color: var(--luxury-charcoal);
            margin: 0 0 16px 0;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .filter-buttons-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(140px, 1fr));
            gap: 12px;
        }

        .filter-btn {
            background: var(--luxury-white);
            border: 2px solid rgba(229, 231, 235, 1);
            border-radius: 12px;
            padding: 16px 12px;
            cursor: pointer;
            transition: all 0.3s ease;
            text-align: center;
            position: relative;
            overflow: hidden;
        }

        .filter-btn:hover {
            border-color: var(--luxury-gold);
            transform: translateY(-2px);
            box-shadow: 0 8px 25px rgba(212, 175, 55, 0.15);
        }

        .filter-btn.active {
            background: linear-gradient(135deg, var(--luxury-gold) 0%, #B8941F 100%);
            border-color: var(--luxury-gold);
            color: var(--luxury-white);
            transform: translateY(-2px);
            box-shadow: 0 8px 25px rgba(212, 175, 55, 0.3);
        }

        .filter-btn-content {
            display: flex;
            flex-direction: column;
            align-items: center;
            gap: 8px;
        }

        .filter-btn-content i {
            font-size: 1.5rem;
            color: var(--luxury-gold);
            transition: all 0.3s ease;
        }

        .filter-btn.active .filter-btn-content i {
            color: var(--luxury-white);
        }

        .filter-btn-label {
            font-size: 0.875rem;
            font-weight: 600;
            color: var(--luxury-charcoal);
            transition: all 0.3s ease;
        }

        .filter-btn.active .filter-btn-label {
            color: var(--luxury-white);
        }

        .filter-btn-count {
            font-size: 0.75rem;
            font-weight: 500;
            color: #6B7280;
            background: rgba(243, 244, 246, 1);
            padding: 4px 8px;
            border-radius: 6px;
            transition: all 0.3s ease;
        }

        .filter-btn.active .filter-btn-count {
            color: var(--luxury-gold);
            background: rgba(255, 255, 255, 0.2);
        }

        /* Enhanced price display for ALL categories */
        .filter-btn-price {
            font-size: 0.75rem;
            font-weight: 600;
            padding: 4px 8px;
            border-radius: 6px;
            margin-top: 4px;
            transition: all 0.3s ease;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            box-shadow: 0 2px 4px rgba(0, 0, 0, 0.1);
        }

        /* Price tier styling */
        .filter-btn-price[data-tier="basic"] {
            color: #059669;
            background: linear-gradient(135deg, #D1FAE5 0%, #A7F3D0 100%);
        }

        .filter-btn-price[data-tier="standard"] {
            color: #0369A1;
            background: linear-gradient(135deg, #DBEAFE 0%, #93C5FD 100%);
        }

        .filter-btn-price[data-tier="luxury"] {
            color: #7C2D12;
            background: linear-gradient(135deg, #FED7AA 0%, #FDBA74 100%);
        }

        .filter-btn-price[data-tier="premium"] {
            color: #6B21A8;
            background: linear-gradient(135deg, #E9D5FF 0%, #C4B5FD 100%);
        }

        .filter-btn-price[data-tier="ultra-luxury"] {
            color: #991B1B;
            background: linear-gradient(135deg, #FEE2E2 0%, #FECACA 100%);
        }

        /* Basic Category Styling (GHS 0-149) */
        .filter-btn.basic-category {
            border-color: #10B981;
            background: linear-gradient(135deg, #ffffff 0%, #f0fdf4 100%);
        }

        .filter-btn.basic-category:hover {
            border-color: #10B981;
            box-shadow: 0 8px 25px rgba(16, 185, 129, 0.15);
        }

        .filter-btn.basic-category.active {
            background: linear-gradient(135deg, #10B981 0%, #059669 100%);
            border-color: #10B981;
        }

        .filter-btn.basic-category .filter-btn-content i {
            color: #10B981;
        }

        .filter-btn.basic-category.active .filter-btn-content i {
            color: var(--luxury-white);
        }

        /* Standard Category Styling (GHS 150-249) */
        .filter-btn.standard-category {
            border-color: #3B82F6;
            background: linear-gradient(135deg, #ffffff 0%, #eff6ff 100%);
        }

        .filter-btn.standard-category:hover {
            border-color: #3B82F6;
            box-shadow: 0 8px 25px rgba(59, 130, 246, 0.15);
        }

        .filter-btn.standard-category.active {
            background: linear-gradient(135deg, #3B82F6 0%, #2563EB 100%);
            border-color: #3B82F6;
        }

        .filter-btn.standard-category .filter-btn-content i {
            color: #3B82F6;
        }

        .filter-btn.standard-category.active .filter-btn-content i {
            color: var(--luxury-white);
        }

        /* Luxury Category Styling (GHS 250-399) */
        .filter-btn.luxury-category {
            border-color: #F59E0B;
            background: linear-gradient(135deg, #ffffff 0%, #fffbeb 100%);
        }

        .filter-btn.luxury-category:hover {
            border-color: #F59E0B;
            box-shadow: 0 8px 25px rgba(245, 158, 11, 0.15);
        }

        .filter-btn.luxury-category.active {
            background: linear-gradient(135deg, #F59E0B 0%, #D97706 100%);
            border-color: #F59E0B;
        }

        .filter-btn.luxury-category .filter-btn-content i {
            color: #F59E0B;
        }

        .filter-btn.luxury-category.active .filter-btn-content i {
            color: var(--luxury-white);
        }

        /* Premium Category Styling (GHS 400-799) */
        .filter-btn.premium-category {
            border-color: #8B5CF6;
            background: linear-gradient(135deg, #ffffff 0%, #faf5ff 100%);
        }

        .filter-btn.premium-category:hover {
            border-color: #8B5CF6;
            box-shadow: 0 8px 25px rgba(139, 92, 246, 0.15);
        }

        .filter-btn.premium-category.active {
            background: linear-gradient(135deg, #8B5CF6 0%, #7C3AED 100%);
            border-color: #8B5CF6;
        }

        .filter-btn.premium-category .filter-btn-content i {
            color: #8B5CF6;
        }

        .filter-btn.premium-category.active .filter-btn-content i {
            color: var(--luxury-white);
        }

        /* Ultra-Luxury Category Styling (GHS 800+) */
        .filter-btn.ultra-luxury-category {
            border-color: #DC2626;
            background: linear-gradient(135deg, #ffffff 0%, #fef2f2 100%);
            position: relative;
        }

        .filter-btn.ultra-luxury-category::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            height: 3px;
            background: linear-gradient(90deg, #DC2626 0%, #EF4444 50%, #DC2626 100%);
            /* Removed animation: shimmer 2s linear infinite; */
        }

        .filter-btn.ultra-luxury-category:hover {
            border-color: #DC2626;
            box-shadow: 0 12px 30px rgba(220, 38, 38, 0.2);
            transform: translateY(-3px);
        }

        .filter-btn.ultra-luxury-category.active {
            background: linear-gradient(135deg, #DC2626 0%, #B91C1C 100%);
            border-color: #DC2626;
        }

        .filter-btn.ultra-luxury-category .filter-btn-content i {
            color: #DC2626;
            font-size: 1.75rem;
        }

        .filter-btn.ultra-luxury-category.active .filter-btn-content i {
            color: var(--luxury-white);
        }

        /* Active state price styling */
        .filter-btn.active .filter-btn-price {
            color: var(--luxury-white) !important;
            background: rgba(255, 255, 255, 0.2) !important;
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.2);
        }

        /* All Rooms Button Special Styling */
        .filter-btn.all-rooms-btn {
            border-color: var(--luxury-gold);
            background: linear-gradient(135deg, #ffffff 0%, #fffbeb 100%);
            position: relative;
        }

        .filter-btn.all-rooms-btn::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            height: 3px;
            background: linear-gradient(90deg, var(--luxury-gold) 0%, #F59E0B 50%, var(--luxury-gold) 100%);
            /* Removed shimmer animation */
        }

        .filter-btn.all-rooms-btn:hover {
            border-color: var(--luxury-gold);
            box-shadow: 0 12px 30px rgba(212, 175, 55, 0.2);
            transform: translateY(-3px);
        }

        .filter-btn.all-rooms-btn.active {
            background: linear-gradient(135deg, var(--luxury-gold) 0%, #B8941F 100%);
            border-color: var(--luxury-gold);
        }

        .filter-btn.all-rooms-btn .filter-btn-content i {
            color: var(--luxury-gold);
            font-size: 2rem;
        }

        .filter-btn.all-rooms-btn.active .filter-btn-content i {
            color: var(--luxury-white);
        }

        .filter-btn-price.all-rooms-price {
            color: var(--luxury-gold);
            background: linear-gradient(135deg, #FEF3C7 0%, #FDE68A 100%);
            font-weight: 700;
            border: 1px solid rgba(212, 175, 55, 0.3);
        }

        .filter-btn.all-rooms-btn.active .filter-btn-price.all-rooms-price {
            color: var(--luxury-white) !important;
            background: rgba(255, 255, 255, 0.25) !important;
            border-color: rgba(255, 255, 255, 0.3);
        }

        /* Enhanced filter button layout for all categories */
        .filter-btn-content {
            display: flex;
            flex-direction: column;
            align-items: center;
            gap: 8px;
            min-height: 100px;
            justify-content: center;
            padding: 12px 8px;
            position: relative;
        }

        .filter-btn-label {
            font-size: 0.875rem;
            font-weight: 700;
            color: var(--luxury-charcoal);
            transition: all 0.3s ease;
            text-align: center;
            line-height: 1.2;
        }

        .filter-btn.active .filter-btn-label {
            color: var(--luxury-white);
        }

        .filter-btn-count {
            font-size: 0.75rem;
            font-weight: 600;
            color: #6B7280;
            background: rgba(243, 244, 246, 1);
            padding: 4px 8px;
            border-radius: 6px;
            transition: all 0.3s ease;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .filter-btn.active .filter-btn-count {
            color: var(--luxury-white);
            background: rgba(255, 255, 255, 0.2);
        }

        /* Enhanced icon styling */
        .filter-btn-content i {
            font-size: 1.75rem;
            transition: all 0.3s ease;
            margin-bottom: 4px;
        }

        /* Responsive adjustments */
        @media (max-width: 768px) {
            .simple-filter-panel.active {
                max-height: 90vh;
            }

            .filter-panel-content {
                min-height: 300px;
                max-height: 90vh;
            }

            .filter-panel-header {
                padding: 20px 24px;
            }

            .filter-section {
                padding: 16px 24px;
            }

            .filter-buttons-grid {
                grid-template-columns: repeat(auto-fit, minmax(120px, 1fr));
                gap: 10px;
            }

            .filter-btn-content {
                min-height: 85px;
                padding: 8px 6px;
                gap: 5px;
            }

            .filter-btn-content i {
                font-size: 1.4rem;
            }

            .filter-btn-label {
                font-size: 0.8rem;
                line-height: 1.1;
            }

            .filter-btn-count,
            .filter-btn-price {
                font-size: 0.7rem;
                padding: 3px 6px;
            }

            .active-filters-section {
                padding: 16px 24px;
            }
        }

        @media (max-width: 480px) {
            .simple-filter-panel.active {
                max-height: 95vh;
            }

            .filter-buttons-grid {
                grid-template-columns: repeat(auto-fit, minmax(100px, 1fr));
                gap: 8px;
            }

            .filter-btn-content {
                min-height: 80px;
                padding: 6px 4px;
            }

            .filter-btn-label {
                font-size: 0.75rem;
            }
        }

        /* Status Filter Buttons */
        .status-filter-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(120px, 1fr));
            gap: 12px;
        }

        .status-filter-btn {
            background: var(--luxury-white);
            border: 2px solid rgba(229, 231, 235, 1);
            border-radius: 12px;
            padding: 14px 12px;
            cursor: pointer;
            transition: all 0.3s ease;
            text-align: center;
        }

        .status-filter-btn:hover {
            border-color: #6B7280;
            transform: translateY(-1px);
            box-shadow: 0 4px 15px rgba(0, 0, 0, 0.1);
        }

        .status-filter-btn.active {
            background: linear-gradient(135deg, #374151 0%, #1F2937 100%);
            border-color: #374151;
            color: var(--luxury-white);
            transform: translateY(-1px);
            box-shadow: 0 6px 20px rgba(55, 65, 81, 0.3);
        }

        .status-btn-content {
            display: flex;
            flex-direction: column;
            align-items: center;
            gap: 6px;
        }

        .status-btn-content i {
            font-size: 1.25rem;
            transition: all 0.3s ease;
        }

        .status-btn-label {
            font-size: 0.875rem;
            font-weight: 600;
            color: var(--luxury-charcoal);
            transition: all 0.3s ease;
        }

        .status-filter-btn.active .status-btn-label {
            color: var(--luxury-white);
        }

        .status-btn-count {
            font-size: 0.75rem;
            font-weight: 500;
            color: #6B7280;
            background: rgba(243, 244, 246, 1);
            padding: 3px 6px;
            border-radius: 4px;
            transition: all 0.3s ease;
        }

        .status-filter-btn.active .status-btn-count {
            color: #E5E7EB;
            background: rgba(255, 255, 255, 0.15);
        }

        /* Active Filters Section */
        .active-filters-section {
            padding: 20px 28px;
            background: rgba(249, 250, 251, 0.5);
            border-radius: 0 0 16px 16px;
        }

        .active-filters-list {
            display: flex;
            flex-wrap: wrap;
            gap: 8px;
            margin-bottom: 16px;
        }

        .active-filter-tag {
            background: var(--luxury-gold);
            color: var(--luxury-white);
            padding: 6px 12px;
            border-radius: 20px;
            font-size: 0.875rem;
            font-weight: 500;
            display: flex;
            align-items: center;
            gap: 6px;
        }

        .active-filter-tag i {
            cursor: pointer;
            opacity: 0.8;
            transition: opacity 0.2s ease;
        }

        .active-filter-tag i:hover {
            opacity: 1;
        }

        .clear-all-filters-btn {
            background: transparent;
            border: 2px solid #DC2626;
            color: #DC2626;
            padding: 8px 16px;
            border-radius: 8px;
            font-size: 0.875rem;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s ease;
            display: flex;
            align-items: center;
            gap: 6px;
        }

        .clear-all-filters-btn:hover {
            background: #DC2626;
            color: var(--luxury-white);
            transform: translateY(-1px);
        }

        /* Notification Toast Styles */
        .notification-toast {
            position: fixed;
            top: 20px;
            right: 20px;
            z-index: 9999;
            min-width: 300px;
            max-width: 500px;
            border-radius: 12px;
            box-shadow: 0 10px 25px rgba(0, 0, 0, 0.15);
            animation: slideInRight 0.3s ease-out;
            font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
        }

        .notification-success {
            background: linear-gradient(135deg, #10B981 0%, #059669 100%);
            color: white;
        }

        .notification-error {
            background: linear-gradient(135deg, #EF4444 0%, #DC2626 100%);
            color: white;
        }

        .notification-info {
            background: linear-gradient(135deg, #3B82F6 0%, #2563EB 100%);
            color: white;
        }

        .notification-content {
            display: flex;
            align-items: center;
            padding: 16px 20px;
            gap: 12px;
        }

        .notification-content i {
            font-size: 1.2rem;
            flex-shrink: 0;
        }

        .notification-content span {
            flex: 1;
            font-weight: 500;
            line-height: 1.4;
        }

        .notification-close {
            background: none;
            border: none;
            color: inherit;
            cursor: pointer;
            padding: 4px;
            border-radius: 4px;
            transition: background-color 0.2s ease;
            flex-shrink: 0;
        }

        .notification-close:hover {
            background: rgba(255, 255, 255, 0.2);
        }

        @keyframes slideInRight {
            from {
                transform: translateX(100%);
                opacity: 0;
            }
            to {
                transform: translateX(0);
                opacity: 1;
            }
        }

        /* Room Action Button Loading States */
        .action-btn:disabled {
            opacity: 0.6;
            cursor: not-allowed;
        }

        .action-btn .fa-spinner {
            animation: spin 1s linear infinite;
        }

        @keyframes spin {
            from { transform: rotate(0deg); }
            to { transform: rotate(360deg); }
        }

        /* Responsive Design for Dropdown */
        @media (max-width: 768px) {
            .filter-columns {
                grid-template-columns: 1fr;
                gap: 24px;
            }

            .advanced-filters-dropdown.active {
                max-height: 800px;
            }
        }

        @media (max-width: 480px) {
            .filters-dropdown-header {
                padding: 16px 20px;
            }

            .filters-dropdown-body {
                padding: 20px;
            }

            .filters-dropdown-footer {
                padding: 12px 20px;
                flex-direction: column;
            }

            .filter-action-btn {
                justify-content: center;
            }

            .advanced-filters-dropdown.active {
                max-height: 900px;
            }
        }

        /* Responsive Design for Silicon Valley Search */
        @media (max-width: 768px) {
            .search-command-center {
                padding: 24px;
                border-radius: 12px;
            }

            .search-input-group {
                flex-direction: column;
                align-items: stretch;
                padding: 8px;
            }

            .search-icon-container {
                width: 100%;
                height: 40px;
                border-bottom: 1px solid rgba(229, 231, 235, 1);
                margin-bottom: 8px;
            }

            .search-command-input {
                padding: 12px 16px;
                font-size: 16px;
            }

            .search-actions-inline {
                justify-content: center;
                padding: 8px 0 0 0;
                border-top: 1px solid rgba(229, 231, 235, 1);
            }

            .search-meta-bar {
                flex-direction: column;
                gap: 16px;
                align-items: stretch;
            }

            .search-quick-actions {
                justify-content: center;
            }

            .advanced-filters-slide-panel {
                width: 100vw;
                right: -100vw;
            }

            .advanced-filters-slide-panel.active {
                right: 0;
            }

            .panel-header {
                padding: 24px 20px 20px;
            }

            .panel-body {
                padding: 24px 20px;
            }

            .panel-footer {
                padding: 20px;
            }

            .panel-actions {
                flex-direction: column;
            }

            .panel-action-btn {
                justify-content: center;
            }
        }

        @media (max-width: 480px) {
            .search-command-center {
                padding: 16px;
                margin: 0 -16px;
                border-radius: 0;
                border-left: none;
                border-right: none;
            }

            .filter-sections-grid {
                gap: 20px;
            }

            .filter-section {
                padding: 16px;
            }
        }

        .filters-grid {
            display: grid;
            grid-template-columns: 1fr 1fr 2fr auto;
            gap: var(--space-lg);
            align-items: end;
        }

        .filter-group {
            display: flex;
            flex-direction: column;
            gap: var(--space-sm);
        }

        .filter-label {
            font-weight: 600;
            color: var(--luxury-black);
            font-size: 0.875rem;
            display: flex;
            align-items: center;
            gap: var(--space-sm);
            text-transform: uppercase;
            letter-spacing: 0.05em;
        }

        .filter-label i {
            color: var(--luxury-gold);
        }

        .filter-input,
        .filter-select {
            padding: 14px 18px;
            border: 1px solid rgba(229, 231, 235, 1);
            border-radius: 8px;
            font-size: 0.95rem;
            font-weight: 500;
            transition: all 0.2s ease;
            background: var(--luxury-white);
            color: var(--luxury-black);
            font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
            line-height: 1.5;
        }

        .filter-input:focus,
        .filter-select:focus {
            outline: none;
            border-color: var(--luxury-gold);
            box-shadow: 0 0 0 3px rgba(212, 175, 55, 0.1);
            background: var(--luxury-white);
        }

        .filter-input:hover,
        .filter-select:hover {
            border-color: rgba(156, 163, 175, 1);
        }

        .filter-select {
            background-image: url("data:image/svg+xml,%3csvg xmlns='http://www.w3.org/2000/svg' fill='none' viewBox='0 0 20 20'%3e%3cpath stroke='%236b7280' stroke-linecap='round' stroke-linejoin='round' stroke-width='1.5' d='m6 8 4 4 4-4'/%3e%3c/svg%3e");
            background-repeat: no-repeat;
            background-position: right 12px center;
            background-size: 16px;
            padding-right: 40px;
            appearance: none;
            -webkit-appearance: none;
            -moz-appearance: none;
            cursor: pointer;
        }

        .filter-select:focus {
            background-image: url("data:image/svg+xml,%3csvg xmlns='http://www.w3.org/2000/svg' fill='none' viewBox='0 0 20 20'%3e%3cpath stroke='%23D4AF37' stroke-linecap='round' stroke-linejoin='round' stroke-width='2' d='m6 8 4 4 4-4'/%3e%3c/svg%3e");
        }

        .filter-select:hover {
            background-image: url("data:image/svg+xml,%3csvg xmlns='http://www.w3.org/2000/svg' fill='none' viewBox='0 0 20 20'%3e%3cpath stroke='%23374151' stroke-linecap='round' stroke-linejoin='round' stroke-width='1.5' d='m6 8 4 4 4-4'/%3e%3c/svg%3e");
        }

        /* Executive Select Options Styling */
        .filter-select option {
            padding: 12px 16px;
            background: var(--luxury-white);
            color: var(--luxury-black);
            font-weight: 500;
            border: none;
            font-size: 0.95rem;
        }

        .filter-select option:hover {
            background: rgba(249, 250, 251, 1);
        }

        .filter-select option:checked {
            background: var(--luxury-gold);
            color: var(--luxury-white);
            font-weight: 600;
        }

        /* Professional Input Placeholder */
        .filter-input::placeholder {
            color: rgba(156, 163, 175, 1);
            font-weight: 400;
        }

        .filter-input:focus::placeholder {
            color: rgba(156, 163, 175, 0.7);
        }

        /* Executive Select Wrapper */
        .executive-select-wrapper {
            position: relative;
            display: block;
            width: 100%;
        }

        /* Fallback dropdown arrow using pseudo-element */
        .executive-select-wrapper::after {
            content: '';
            position: absolute;
            top: 50%;
            right: 12px;
            transform: translateY(-50%);
            width: 0;
            height: 0;
            border-left: 5px solid transparent;
            border-right: 5px solid transparent;
            border-top: 6px solid #6B7280;
            pointer-events: none;
            z-index: 1;
        }

        .executive-select-wrapper:hover::after {
            border-top-color: #374151;
        }

        /* Hide fallback arrow when select is focused (SVG arrow will show) */
        .executive-select-wrapper:focus-within::after {
            border-top-color: #D4AF37;
        }

        /* Professional Filter Group */
        .filter-group {
            display: flex;
            flex-direction: column;
            gap: 8px;
            margin-bottom: 20px;
        }

        .filter-label {
            display: flex;
            align-items: center;
            gap: 8px;
            font-size: 0.875rem;
            font-weight: 600;
            color: var(--luxury-black);
            margin-bottom: 4px;
            text-transform: uppercase;
            letter-spacing: 0.025em;
        }

        .filter-label i {
            color: var(--luxury-gold);
            font-size: 0.875rem;
            width: 16px;
        }

        /* Additional browser-specific dropdown styling */
        .filter-select::-ms-expand {
            display: none;
        }

        /* Firefox specific */
        @-moz-document url-prefix() {
            .filter-select {
                background-image: url("data:image/svg+xml,%3csvg xmlns='http://www.w3.org/2000/svg' fill='none' viewBox='0 0 20 20'%3e%3cpath stroke='%236b7280' stroke-linecap='round' stroke-linejoin='round' stroke-width='1.5' d='m6 8 4 4 4-4'/%3e%3c/svg%3e");
                text-indent: 0.01px;
                text-overflow: '';
            }
        }

        /* Safari specific */
        @media screen and (-webkit-min-device-pixel-ratio:0) {
            .filter-select {
                background-image: url("data:image/svg+xml,%3csvg xmlns='http://www.w3.org/2000/svg' fill='none' viewBox='0 0 20 20'%3e%3cpath stroke='%236b7280' stroke-linecap='round' stroke-linejoin='round' stroke-width='1.5' d='m6 8 4 4 4-4'/%3e%3c/svg%3e");
            }
        }

        .filter-actions {
            display: flex;
            gap: var(--space-sm);
        }

        .filter-btn {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 12px 24px;
            border-radius: 8px;
            font-weight: 600;
            font-size: 0.875rem;
            text-decoration: none;
            transition: all 0.2s ease;
            cursor: pointer;
            border: 1px solid transparent;
            font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
            line-height: 1.5;
        }

        .filter-btn.apply {
            background: var(--luxury-gold);
            color: var(--luxury-white);
            border-color: var(--luxury-gold);
        }

        .filter-btn.apply:hover {
            background: #B8941F;
            border-color: #B8941F;
            transform: translateY(-1px);
            box-shadow: 0 4px 12px rgba(212, 175, 55, 0.3);
        }

        .filter-btn.reset {
            background: var(--luxury-white);
            color: #6B7280;
            border-color: rgba(229, 231, 235, 1);
        }

        .filter-btn.reset:hover {
            background: rgba(249, 250, 251, 1);
            border-color: rgba(156, 163, 175, 1);
            color: #374151;
            transform: translateY(-1px);
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.1);
        }

        .filter-btn:active {
            transform: translateY(0);
        }

        .filter-btn i {
            font-size: 0.875rem;
        }

        /* Premium Room Cards */
        .premium-rooms-container {
            background: linear-gradient(135deg, var(--luxury-white) 0%, rgba(248, 250, 252, 0.8) 100%);
            border-radius: var(--radius-2xl);
            padding: var(--space-2xl);
            box-shadow: var(--shadow-luxury);
            border: 1px solid rgba(212, 175, 55, 0.1);
            margin-bottom: var(--space-2xl);
        }

        .rooms-grid-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: var(--space-2xl);
        }

        .rooms-grid-title {
            font-family: var(--font-display);
            font-size: 1.75rem;
            font-weight: 700;
            color: var(--luxury-black);
            display: flex;
            align-items: center;
            gap: var(--space-md);
        }

        .rooms-grid-title i {
            color: var(--luxury-gold);
        }

        .rooms-count {
            font-size: 0.875rem;
            color: var(--luxury-gray);
            font-weight: 500;
        }

        .rooms-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(350px, 1fr));
            gap: var(--space-xl);
        }

        .premium-room-card {
            background: linear-gradient(135deg, var(--luxury-white) 0%, var(--luxury-pearl) 100%);
            border-radius: var(--radius-2xl);
            overflow: hidden;
            box-shadow: var(--shadow-luxury);
            border: 1px solid rgba(212, 175, 55, 0.1);
            transition: all var(--transition-luxury);
            position: relative;
        }

        .premium-room-card:hover {
            transform: translateY(-8px);
            box-shadow: var(--shadow-luxury-hover);
        }

        .room-image-container {
            position: relative;
            height: 250px;
            overflow: hidden;
        }

        .room-image {
            width: 100%;
            height: 100%;
            object-fit: cover;
            transition: transform var(--transition-luxury);
        }

        .premium-room-card:hover .room-image {
            transform: scale(1.05);
        }

        .room-badges {
            position: absolute;
            top: var(--space-md);
            right: var(--space-md);
            display: flex;
            flex-direction: column;
            gap: var(--space-sm);
        }

        .room-status-badge {
            display: inline-flex;
            align-items: center;
            gap: var(--space-xs);
            padding: var(--space-xs) var(--space-sm);
            border-radius: var(--radius-lg);
            font-size: 0.75rem;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.05em;
            backdrop-filter: blur(10px);
        }

        .room-status-badge.status-success {
            background: rgba(16, 185, 129, 0.9);
            color: var(--luxury-white);
        }

        .room-status-badge.status-warning {
            background: rgba(245, 158, 11, 0.9);
            color: var(--luxury-white);
        }

        .room-status-badge.status-danger {
            background: rgba(239, 68, 68, 0.9);
            color: var(--luxury-white);
        }

        .room-occupancy-badge {
            display: inline-flex;
            align-items: center;
            gap: var(--space-xs);
            padding: var(--space-xs) var(--space-sm);
            border-radius: var(--radius-lg);
            font-size: 0.75rem;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.05em;
            background: rgba(59, 130, 246, 0.9);
            color: var(--luxury-white);
            backdrop-filter: blur(10px);
        }

        .room-gallery-badge {
            display: inline-flex;
            align-items: center;
            gap: var(--space-xs);
            padding: var(--space-xs) var(--space-sm);
            border-radius: var(--radius-lg);
            font-size: 0.75rem;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.05em;
            background: rgba(16, 185, 129, 0.9);
            color: var(--luxury-white);
            backdrop-filter: blur(10px);
        }

        .room-number-overlay {
            position: absolute;
            top: var(--space-md);
            left: var(--space-md);
            background: linear-gradient(135deg, var(--luxury-gold) 0%, var(--luxury-gold-light) 100%);
            color: var(--luxury-white);
            padding: var(--space-sm) var(--space-md);
            border-radius: var(--radius-lg);
            font-weight: 700;
            font-size: 1.125rem;
            box-shadow: var(--shadow-soft);
        }

        .room-content {
            padding: var(--space-xl);
        }

        .room-header {
            margin-bottom: var(--space-lg);
        }

        .room-title {
            font-family: var(--font-display);
            font-size: 1.25rem;
            font-weight: 700;
            color: var(--luxury-black);
            margin: 0 0 var(--space-xs) 0;
        }

        .room-category {
            font-size: 1rem;
            color: var(--luxury-gold);
            font-weight: 600;
            margin: 0;
        }

        .room-specs {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: var(--space-md);
            margin-bottom: var(--space-lg);
        }

        .spec-item {
            display: flex;
            align-items: center;
            gap: var(--space-sm);
        }

        .spec-item i {
            color: var(--luxury-gold);
            font-size: 0.875rem;
            width: 16px;
        }

        .spec-label {
            font-size: 0.75rem;
            color: var(--luxury-gray);
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.05em;
        }

        .spec-value {
            font-size: 0.875rem;
            color: var(--luxury-black);
            font-weight: 600;
            margin-left: auto;
        }

        .room-features {
            display: flex;
            flex-wrap: wrap;
            gap: var(--space-sm);
            margin-bottom: var(--space-lg);
        }

        .feature-badge {
            display: inline-flex;
            align-items: center;
            gap: var(--space-xs);
            padding: var(--space-xs) var(--space-sm);
            background: linear-gradient(135deg, rgba(212, 175, 55, 0.1) 0%, rgba(212, 175, 55, 0.05) 100%);
            color: var(--luxury-gold);
            border: 1px solid rgba(212, 175, 55, 0.2);
            border-radius: var(--radius-md);
            font-size: 0.75rem;
            font-weight: 600;
        }

        .room-price {
            display: flex;
            align-items: baseline;
            gap: var(--space-xs);
            margin-bottom: var(--space-lg);
        }

        .price-amount {
            font-family: var(--font-display);
            font-size: 1.5rem;
            font-weight: 700;
            color: var(--luxury-gold);
        }

        .price-period {
            font-size: 0.875rem;
            color: var(--luxury-gray);
            font-weight: 500;
        }

        .room-actions {
            display: flex;
            gap: var(--space-sm);
            justify-content: center;
        }

        .action-btn {
            width: 40px;
            height: 40px;
            border: none;
            border-radius: var(--radius-lg);
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 0.875rem;
            cursor: pointer;
            transition: all var(--transition-luxury);
            box-shadow: var(--shadow-soft);
        }

        .action-btn:hover {
            transform: translateY(-2px);
            box-shadow: var(--shadow-medium);
        }

        /* Notification Badge Styles */
        .notification-badge {
            position: absolute;
            top: -8px;
            right: -8px;
            background: #ef4444;
            color: white;
            border-radius: 50%;
            width: 20px;
            height: 20px;
            font-size: 0.75rem;
            font-weight: 600;
            display: flex;
            align-items: center;
            justify-content: center;
            border: 2px solid var(--luxury-white);
            transition: all 0.3s ease;
        }

        .notification-badge.has-notifications {
            background: #ef4444;
            animation: pulse-notification 2s infinite;
        }

        .notification-badge.no-notifications {
            background: #6b7280;
            opacity: 0.7;
        }

        @keyframes pulse-notification {
            0%, 100% {
                transform: scale(1);
            }
            50% {
                transform: scale(1.1);
            }
        }

        .action-btn.edit {
            background: linear-gradient(135deg, #F59E0B 0%, #FBBF24 100%);
            color: var(--luxury-white);
        }

        .action-btn.view {
            background: linear-gradient(135deg, #6B7280 0%, #9CA3AF 100%);
            color: var(--luxury-white);
        }

        .action-btn.maintenance {
            background: linear-gradient(135deg, #8B5CF6 0%, #A78BFA 100%);
            color: var(--luxury-white);
        }

        .action-btn.delete {
            background: linear-gradient(135deg, #EF4444 0%, #F87171 100%);
            color: var(--luxury-white);
        }

        /* Empty State */
        .empty-state-rooms {
            text-align: center;
            padding: var(--space-3xl);
        }

        .empty-state-rooms .empty-state-icon {
            width: 80px;
            height: 80px;
            background: linear-gradient(135deg, var(--luxury-gold) 0%, var(--luxury-gold-light) 100%);
            border-radius: var(--radius-full);
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto var(--space-xl);
            font-size: 2rem;
            color: var(--luxury-white);
            box-shadow: var(--shadow-soft);
        }

        .empty-state-rooms .empty-state-title {
            font-family: var(--font-display);
            font-size: 1.5rem;
            font-weight: 700;
            color: var(--luxury-black);
            margin-bottom: var(--space-md);
        }

        .empty-state-rooms .empty-state-message {
            font-size: 1rem;
            color: var(--luxury-gray);
            margin-bottom: var(--space-xl);
            max-width: 500px;
            margin-left: auto;
            margin-right: auto;
        }

        .empty-state-actions {
            display: flex;
            gap: var(--space-md);
            justify-content: center;
            flex-wrap: wrap;
        }

        /* Responsive Design */
        @media (max-width: 1200px) {
            .filters-grid {
                grid-template-columns: 1fr;
                gap: var(--space-md);
            }

            .filter-actions {
                justify-content: center;
            }

            .rooms-grid {
                grid-template-columns: repeat(auto-fill, minmax(300px, 1fr));
            }
        }

        @media (max-width: 768px) {
            .stats-overview {
                grid-template-columns: repeat(2, 1fr);
            }

            .rooms-grid {
                grid-template-columns: 1fr;
            }

            .room-specs {
                grid-template-columns: 1fr;
            }

            .room-actions {
                flex-wrap: wrap;
            }

            .action-btn {
                width: 35px;
                height: 35px;
                font-size: 0.75rem;
            }
        }

        @media (max-width: 480px) {
            .stats-overview {
                grid-template-columns: 1fr;
            }
        }

        /* Premium Wizard Form Styles */
        .premium-wizard-container {
            font-family: var(--font-primary);
            background: linear-gradient(135deg, #fafbfc 0%, #f8fafc 100%);
            border-radius: 20px;
            overflow: hidden;
            min-height: 600px;
        }

        .wizard-header-section {
            background: linear-gradient(135deg, var(--luxury-black) 0%, var(--luxury-charcoal) 100%);
            padding: 2rem;
            margin-bottom: 0;
        }

        /* Wizard Progress Steps */
        .wizard-progress {
            display: flex;
            justify-content: center;
            align-items: center;
            gap: 2rem;
            margin-top: 2rem;
            padding: 1.5rem;
            background: rgba(255, 255, 255, 0.1);
            border-radius: 16px;
            backdrop-filter: blur(10px);
        }

        .wizard-step {
            display: flex;
            flex-direction: column;
            align-items: center;
            gap: 0.5rem;
            cursor: pointer;
            transition: all var(--transition-base);
            opacity: 0.6;
        }

        .wizard-step.active {
            opacity: 1;
        }

        .wizard-step.completed {
            opacity: 1;
        }

        .step-circle {
            width: 50px;
            height: 50px;
            border-radius: 50%;
            background: rgba(255, 255, 255, 0.2);
            border: 2px solid rgba(255, 255, 255, 0.3);
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.25rem;
            color: rgba(255, 255, 255, 0.8);
            transition: all var(--transition-base);
        }

        .wizard-step.active .step-circle {
            background: var(--luxury-gold);
            border-color: var(--luxury-gold);
            color: var(--luxury-white);
            box-shadow: 0 8px 25px rgba(212, 175, 55, 0.4);
        }

        .wizard-step.completed .step-circle {
            background: #10b981;
            border-color: #10b981;
            color: var(--luxury-white);
        }

        .step-label {
            color: rgba(255, 255, 255, 0.8);
            font-size: 0.875rem;
            font-weight: 600;
            text-align: center;
        }

        .wizard-step.active .step-label {
            color: var(--luxury-white);
        }

        /* Wizard Step Content */
        .premium-wizard-form {
            padding: 2rem;
        }

        .wizard-step-content {
            display: none;
            animation: fadeInUp 0.5s ease-out;
        }

        .wizard-step-content.active {
            display: block;
        }

        .step-header {
            text-align: center;
            margin-bottom: 2rem;
            padding-bottom: 1.5rem;
            border-bottom: 2px solid rgba(212, 175, 55, 0.1);
        }

        .step-title {
            color: var(--luxury-black);
            font-size: 1.75rem;
            font-weight: 600;
            margin-bottom: 0.5rem;
            font-family: var(--font-display);
        }

        .step-description {
            color: var(--luxury-gray);
            font-size: 1.1rem;
            margin: 0;
        }

        .room-preview-card {
            display: flex;
            align-items: center;
            gap: 1.5rem;
            background: rgba(255, 255, 255, 0.1);
            padding: 1.5rem;
            border-radius: 16px;
            backdrop-filter: blur(10px);
            border: 1px solid rgba(255, 255, 255, 0.2);
        }

        .room-preview-icon {
            width: 60px;
            height: 60px;
            background: var(--luxury-gold);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.5rem;
            color: var(--luxury-white);
            box-shadow: 0 8px 25px rgba(212, 175, 55, 0.3);
        }

        .room-preview-info {
            flex: 1;
        }

        .room-preview-title {
            color: var(--luxury-white);
            font-size: 1.5rem;
            font-weight: 600;
            margin: 0 0 0.25rem 0;
            font-family: var(--font-display);
        }

        .room-preview-category {
            color: rgba(255, 255, 255, 0.8);
            margin: 0 0 0.5rem 0;
            font-size: 0.95rem;
        }

        .room-preview-price {
            color: var(--luxury-gold);
            font-size: 1.25rem;
            font-weight: 700;
            margin: 0;
        }

        .room-preview-status {
            text-align: right;
        }

        .status-indicator {
            padding: 0.5rem 1rem;
            border-radius: 25px;
            font-size: 0.8rem;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.5px;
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

        .premium-form {
            padding: 2rem;
        }

        .form-section {
            margin-bottom: 2.5rem;
            background: var(--luxury-white);
            border-radius: 16px;
            padding: 2rem;
            box-shadow: 0 4px 20px rgba(0, 0, 0, 0.08);
            border: 1px solid rgba(212, 175, 55, 0.1);
        }

        .section-header {
            display: flex;
            align-items: center;
            gap: 0.75rem;
            margin-bottom: 1.5rem;
            padding-bottom: 1rem;
            border-bottom: 2px solid rgba(212, 175, 55, 0.1);
        }

        .section-icon {
            color: var(--luxury-gold);
            font-size: 1.25rem;
        }

        .section-title {
            color: var(--luxury-black);
            font-weight: 600;
            margin: 0;
            font-size: 1.1rem;
            font-family: var(--font-display);
        }

        .form-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 2rem;
        }

        .form-grid.three-column {
            grid-template-columns: 1fr 1fr 1fr;
        }

        .form-group {
            position: relative;
        }

        .premium-label {
            display: flex;
            align-items: center;
            gap: 0.5rem;
            font-weight: 600;
            color: var(--luxury-charcoal);
            margin-bottom: 0.75rem;
            font-size: 0.95rem;
        }

        .label-icon {
            color: var(--luxury-gold);
            font-size: 0.9rem;
        }

        .required-indicator {
            color: #ef4444;
            font-weight: 700;
        }

        .premium-input {
            width: 100%;
            padding: 1rem 1.25rem;
            border: 2px solid #e5e7eb;
            border-radius: 12px;
            font-size: 1rem;
            background: var(--luxury-white);
            transition: all var(--transition-base);
            font-family: var(--font-primary);
        }

        .premium-input:focus {
            outline: none;
            border-color: var(--luxury-gold);
            box-shadow: 0 0 0 3px rgba(212, 175, 55, 0.1);
            transform: translateY(-1px);
        }

        .input-border {
            position: absolute;
            bottom: 0;
            left: 0;
            width: 0;
            height: 2px;
            background: var(--luxury-gold);
            transition: width var(--transition-base);
        }

        .premium-input:focus + .input-border {
            width: 100%;
        }

        .input-with-unit {
            position: relative;
            display: flex;
            align-items: center;
        }

        .input-unit {
            position: absolute;
            right: 1rem;
            color: var(--luxury-gray);
            font-weight: 600;
            pointer-events: none;
        }

        .input-currency {
            position: absolute;
            left: 1rem;
            color: var(--luxury-gold);
            font-weight: 700;
            pointer-events: none;
            z-index: 2;
        }

        .price-input {
            padding-left: 3.5rem;
        }

        .premium-select-wrapper {
            position: relative;
        }

        .premium-select {
            width: 100%;
            padding: 1rem 3rem 1rem 1.25rem;
            border: 2px solid #e5e7eb;
            border-radius: 12px;
            font-size: 1rem;
            background: var(--luxury-white);
            appearance: none;
            cursor: pointer;
            transition: all var(--transition-base);
            font-family: var(--font-primary);
        }

        .premium-select:focus {
            outline: none;
            border-color: var(--luxury-gold);
            box-shadow: 0 0 0 3px rgba(212, 175, 55, 0.1);
        }

        .select-arrow {
            position: absolute;
            right: 1rem;
            top: 50%;
            transform: translateY(-50%);
            color: var(--luxury-gold);
            pointer-events: none;
            transition: transform var(--transition-base);
        }

        .premium-select:focus + .select-arrow {
            transform: translateY(-50%) rotate(180deg);
        }

        .premium-features {
            display: grid;
            gap: 1rem;
        }

        .feature-toggle {
            position: relative;
        }

        .feature-checkbox {
            position: absolute;
            opacity: 0;
            pointer-events: none;
        }

        .feature-label {
            display: flex;
            align-items: center;
            gap: 1rem;
            padding: 1.25rem;
            border: 2px solid #e5e7eb;
            border-radius: 12px;
            cursor: pointer;
            transition: all var(--transition-base);
            background: var(--luxury-white);
        }

        .feature-label:hover {
            border-color: var(--luxury-gold);
            transform: translateY(-2px);
            box-shadow: 0 8px 25px rgba(0, 0, 0, 0.1);
        }

        .feature-checkbox:checked + .feature-label {
            border-color: var(--luxury-gold);
            background: rgba(212, 175, 55, 0.05);
            box-shadow: 0 8px 25px rgba(212, 175, 55, 0.15);
        }

        .feature-icon {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            background: #f3f4f6;
            display: flex;
            align-items: center;
            justify-content: center;
            color: var(--luxury-gray);
            transition: all var(--transition-base);
        }

        .feature-checkbox:checked + .feature-label .feature-icon {
            background: var(--luxury-gold);
            color: var(--luxury-white);
        }

        .feature-text {
            flex: 1;
        }

        .feature-name {
            display: block;
            font-weight: 600;
            color: var(--luxury-black);
            margin-bottom: 0.25rem;
        }

        .feature-desc {
            display: block;
            font-size: 0.875rem;
            color: var(--luxury-gray);
        }

        /* Image Upload Styles */
        .current-images-section,
        .image-upload-section {
            margin-bottom: 2rem;
        }

        .section-subtitle {
            color: var(--luxury-charcoal);
            font-weight: 600;
            margin-bottom: 1rem;
            font-size: 1.1rem;
        }

        .current-images-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(150px, 1fr));
            gap: 1rem;
            margin-bottom: 1.5rem;
        }

        .current-image-item {
            position: relative;
            border-radius: 12px;
            overflow: hidden;
            aspect-ratio: 4/3;
            background: #f3f4f6;
            border: 2px solid #e5e7eb;
            transition: all var(--transition-base);
        }

        .current-image-item:hover {
            border-color: var(--luxury-gold);
            transform: translateY(-2px);
            box-shadow: 0 8px 25px rgba(0, 0, 0, 0.15);
        }

        .current-image-item img {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }

        .image-actions {
            position: absolute;
            top: 0.5rem;
            right: 0.5rem;
            display: flex;
            gap: 0.25rem;
        }

        .image-action-btn {
            width: 28px;
            height: 28px;
            border-radius: 50%;
            border: none;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 0.75rem;
            cursor: pointer;
            transition: all var(--transition-base);
        }

        .btn-primary-image {
            background: var(--luxury-gold);
            color: var(--luxury-white);
        }

        .btn-delete-image {
            background: #ef4444;
            color: var(--luxury-white);
        }

        .upload-area {
            margin-bottom: 1.5rem;
        }

        .upload-dropzone {
            border: 3px dashed #d1d5db;
            border-radius: 16px;
            padding: 3rem 2rem;
            text-align: center;
            background: var(--luxury-white);
            transition: all var(--transition-base);
            cursor: pointer;
        }

        .upload-dropzone:hover,
        .upload-dropzone.dragover {
            border-color: var(--luxury-gold);
            background: rgba(212, 175, 55, 0.05);
        }

        .upload-icon {
            font-size: 3rem;
            color: var(--luxury-gold);
            margin-bottom: 1rem;
        }

        .upload-title {
            color: var(--luxury-black);
            font-size: 1.25rem;
            font-weight: 600;
            margin-bottom: 0.5rem;
        }

        .upload-description {
            color: var(--luxury-gray);
            margin-bottom: 1.5rem;
        }

        .upload-input {
            display: none;
        }

        .upload-btn {
            background: var(--luxury-gold);
            border-color: var(--luxury-gold);
            padding: 0.75rem 2rem;
            font-weight: 600;
        }

        .upload-btn:hover {
            background: var(--luxury-gold-dark);
            border-color: var(--luxury-gold-dark);
        }

        /* Image Tips */
        .image-tips {
            margin-top: 2rem;
        }

        .tip-card {
            display: flex;
            gap: 1rem;
            padding: 1.5rem;
            background: rgba(59, 130, 246, 0.05);
            border: 1px solid rgba(59, 130, 246, 0.2);
            border-radius: 12px;
        }

        .tip-icon {
            color: #3b82f6;
            font-size: 1.5rem;
            margin-top: 0.25rem;
        }

        .tip-title {
            color: var(--luxury-black);
            font-weight: 600;
            margin-bottom: 0.5rem;
        }

        .tip-list {
            margin: 0;
            padding-left: 1.25rem;
            color: var(--luxury-gray);
        }

        .tip-list li {
            margin-bottom: 0.25rem;
        }

        /* Review Styles */
        .review-sections {
            display: flex;
            flex-direction: column;
            gap: 2rem;
        }

        .review-section {
            background: var(--luxury-white);
            border-radius: 12px;
            padding: 1.5rem;
            border: 1px solid rgba(212, 175, 55, 0.1);
        }

        .review-title {
            color: var(--luxury-black);
            font-weight: 600;
            margin-bottom: 1rem;
            font-size: 1.1rem;
        }

        .review-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 1rem;
        }

        .review-item {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 0.75rem 0;
            border-bottom: 1px solid #f3f4f6;
        }

        .review-item:last-child {
            border-bottom: none;
        }

        .review-label {
            font-weight: 600;
            color: var(--luxury-charcoal);
        }

        .review-value {
            color: var(--luxury-black);
            font-weight: 500;
        }

        .confirmation-section {
            margin-top: 2rem;
        }

        .confirmation-card {
            background: rgba(245, 158, 11, 0.05);
            border: 2px solid rgba(245, 158, 11, 0.2);
            border-radius: 12px;
            padding: 2rem;
            text-align: center;
        }

        .confirmation-icon {
            font-size: 2.5rem;
            color: #f59e0b;
            margin-bottom: 1rem;
        }

        .confirmation-title {
            color: var(--luxury-black);
            font-weight: 600;
            margin-bottom: 1rem;
        }

        .confirmation-text {
            color: var(--luxury-gray);
            margin-bottom: 1.5rem;
            line-height: 1.6;
        }

        .confirmation-check {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 0.5rem;
        }

        /* Wizard Navigation */
        .wizard-navigation {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 2rem;
            background: linear-gradient(135deg, #f8fafc 0%, #f1f5f9 100%);
            border-top: 2px solid rgba(212, 175, 55, 0.1);
            margin-top: 2rem;
        }

        .wizard-btn {
            min-width: 150px;
            padding: 0.75rem 2rem;
            font-weight: 600;
            border-radius: 10px;
        }

        /* Premium Modal Styles */
        .premium-modal-content {
            border: none;
            border-radius: 20px;
            box-shadow: 0 25px 50px rgba(0, 0, 0, 0.25);
            overflow: hidden;
        }

        .premium-modal-footer {
            background: linear-gradient(135deg, #f8fafc 0%, #f1f5f9 100%);
            border-top: 2px solid rgba(212, 175, 55, 0.1);
            padding: 1.5rem 2rem;
        }

        .loading-spinner {
            animation: fadeInUp 0.6s ease-out;
        }

        @keyframes fadeInUp {
            from {
                opacity: 0;
                transform: translateY(30px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        /* Additional Wizard Styles */
        .feature-section {
            margin-bottom: 2rem;
        }

        .feature-badge {
            display: inline-block;
            background: var(--luxury-gold);
            color: var(--luxury-white);
            padding: 0.25rem 0.75rem;
            border-radius: 20px;
            font-size: 0.875rem;
            font-weight: 600;
            margin: 0.25rem;
        }

        .no-features {
            color: var(--luxury-gray);
            font-style: italic;
        }

        .loading-images,
        .no-images,
        .error-loading {
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            padding: 3rem 2rem;
            color: var(--luxury-gray);
            text-align: center;
        }

        .loading-images i,
        .no-images i,
        .error-loading i {
            font-size: 2rem;
            margin-bottom: 1rem;
            opacity: 0.6;
        }

        .upload-progress-item {
            background: var(--luxury-white);
            border: 1px solid #e5e7eb;
            border-radius: 8px;
            padding: 1rem;
            margin-bottom: 0.5rem;
        }

        .progress-info {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 0.5rem;
        }

        .file-name {
            font-weight: 600;
            color: var(--luxury-black);
        }

        .progress-status {
            font-size: 0.875rem;
            color: var(--luxury-gray);
        }

        .progress-bar {
            width: 100%;
            height: 6px;
            background: #f3f4f6;
            border-radius: 3px;
            overflow: hidden;
        }

        .progress-fill {
            height: 100%;
            background: var(--luxury-gold);
            transition: width 0.3s ease;
            border-radius: 3px;
        }

        /* Responsive Design for Wizard */
        @media (max-width: 768px) {
            .form-grid,
            .form-grid.three-column {
                grid-template-columns: 1fr;
                gap: 1.5rem;
            }

            .room-preview-card {
                flex-direction: column;
                text-align: center;
                gap: 1rem;
            }

            .premium-wizard-form {
                padding: 1.5rem;
            }

            .wizard-progress {
                gap: 1rem;
                padding: 1rem;
            }

            .step-circle {
                width: 40px;
                height: 40px;
                font-size: 1rem;
            }

            .step-label {
                font-size: 0.75rem;
            }

            .modal-dialog.modal-xl {
                max-width: 95%;
                margin: 1rem auto;
            }

            .wizard-navigation {
                flex-direction: column;
                gap: 1rem;
            }

            .wizard-btn {
                width: 100%;
            }

            .current-images-grid {
                grid-template-columns: repeat(auto-fill, minmax(120px, 1fr));
            }

            .upload-dropzone {
                padding: 2rem 1rem;
            }

            .review-grid {
                grid-template-columns: 1fr;
            }
        }

        @media (max-width: 480px) {
            .wizard-progress {
                flex-wrap: wrap;
                justify-content: center;
            }

            .wizard-step {
                flex: 0 0 auto;
            }

            .step-header {
                text-align: left;
            }

            .step-title {
                font-size: 1.5rem;
            }
        }

        /* Premium Modal Styles for Maintenance Confirmation */
        .premium-modal-overlay {
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0, 0, 0, 0.6);
            backdrop-filter: blur(8px);
            z-index: 10000;
            display: flex;
            align-items: center;
            justify-content: center;
            opacity: 0;
            visibility: hidden;
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
        }

        .premium-modal-overlay.show {
            opacity: 1;
            visibility: visible;
        }

        .premium-modal-container {
            background: var(--luxury-white);
            border-radius: 20px;
            box-shadow: 0 25px 50px rgba(0, 0, 0, 0.25);
            max-width: 500px;
            width: 90%;
            max-height: 90vh;
            overflow: hidden;
            transform: scale(0.9) translateY(20px);
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            display: flex;
            flex-direction: column;
        }

        .premium-modal-overlay.show .premium-modal-container {
            transform: scale(1) translateY(0);
        }

        .premium-modal-header {
            background: linear-gradient(135deg, var(--luxury-gold) 0%, var(--luxury-gold-light) 100%);
            color: var(--luxury-white);
            padding: 24px 28px;
            display: flex;
            align-items: center;
            gap: 16px;
            position: relative;
        }

        .modal-icon-container {
            width: 50px;
            height: 50px;
            background: rgba(255, 255, 255, 0.2);
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.5rem;
        }

        .modal-title {
            flex: 1;
            font-family: var(--font-display);
            font-size: 1.5rem;
            font-weight: 700;
            margin: 0;
        }

        .modal-close-btn {
            width: 36px;
            height: 36px;
            background: rgba(255, 255, 255, 0.2);
            border: none;
            border-radius: 8px;
            color: var(--luxury-white);
            cursor: pointer;
            display: flex;
            align-items: center;
            justify-content: center;
            transition: all 0.2s ease;
        }

        .modal-close-btn:hover {
            background: rgba(255, 255, 255, 0.3);
            transform: scale(1.05);
        }

        .premium-modal-body {
            padding: 32px 28px;
            flex: 1;
            overflow-y: auto;
            max-height: calc(90vh - 160px); /* Account for header and footer */
        }

        .room-info-section {
            margin-bottom: 24px;
        }

        .room-info-card {
            background: linear-gradient(135deg, #f8fafc 0%, #e2e8f0 100%);
            border-radius: 16px;
            padding: 20px;
            display: flex;
            align-items: center;
            gap: 16px;
            border: 1px solid rgba(212, 175, 55, 0.1);
        }

        .room-info-icon {
            width: 60px;
            height: 60px;
            background: linear-gradient(135deg, var(--luxury-gold) 0%, var(--luxury-gold-light) 100%);
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            color: var(--luxury-white);
            font-size: 1.5rem;
        }

        .room-info-details h4 {
            font-family: var(--font-display);
            font-size: 1.25rem;
            font-weight: 700;
            color: var(--luxury-black);
            margin: 0 0 8px 0;
        }

        .current-status {
            margin: 0;
            font-size: 0.95rem;
            color: var(--luxury-gray);
        }

        .status-indicator {
            font-weight: 600;
            padding: 4px 8px;
            border-radius: 6px;
            font-size: 0.875rem;
        }

        .status-indicator.available {
            background: #D1FAE5;
            color: #065F46;
        }

        .status-indicator.maintenance {
            background: #FEF3C7;
            color: #92400E;
        }

        .status-indicator.out_of_order {
            background: #FEE2E2;
            color: #991B1B;
        }

        .status-change-section {
            text-align: center;
            margin-bottom: 24px;
        }

        .status-change-arrow {
            margin-bottom: 16px;
        }

        .status-change-arrow i {
            font-size: 2rem;
            color: var(--luxury-gold);
            animation: bounce 2s infinite;
        }

        @keyframes bounce {
            0%, 20%, 50%, 80%, 100% {
                transform: translateY(0);
            }
            40% {
                transform: translateY(-10px);
            }
            60% {
                transform: translateY(-5px);
            }
        }

        .new-status-info {
            background: linear-gradient(135deg, #f0f9ff 0%, #e0f2fe 100%);
            border-radius: 12px;
            padding: 16px;
            border: 1px solid rgba(59, 130, 246, 0.2);
        }

        .change-message {
            margin: 0;
            font-size: 1rem;
            color: var(--luxury-charcoal);
            font-weight: 500;
        }

        .confirmation-message {
            background: linear-gradient(135deg, #fefce8 0%, #fef3c7 100%);
            border-radius: 12px;
            padding: 16px;
            border: 1px solid rgba(245, 158, 11, 0.2);
            text-align: center;
        }

        .confirmation-message p {
            margin: 0;
            font-size: 1rem;
            color: var(--luxury-charcoal);
            font-weight: 500;
        }

        .premium-modal-footer {
            background: #f8fafc;
            padding: 20px 28px;
            display: flex;
            gap: 12px;
            justify-content: flex-end;
            flex-shrink: 0;
            border-top: 1px solid #e5e7eb;
        }

        .modal-btn {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 12px 24px;
            border: none;
            border-radius: 10px;
            font-weight: 600;
            font-size: 0.95rem;
            cursor: pointer;
            transition: all 0.3s ease;
            text-decoration: none;
        }

        .modal-btn.secondary {
            background: var(--luxury-white);
            color: var(--luxury-gray);
            border: 2px solid #e5e7eb;
        }

        .modal-btn.secondary:hover {
            background: #f9fafb;
            border-color: #d1d5db;
            color: var(--luxury-charcoal);
            transform: translateY(-1px);
        }

        .modal-btn.primary {
            background: linear-gradient(135deg, var(--luxury-gold) 0%, var(--luxury-gold-light) 100%);
            color: var(--luxury-white);
            box-shadow: 0 4px 12px rgba(212, 175, 55, 0.3);
        }

        .modal-btn.primary:hover {
            background: linear-gradient(135deg, #B8941F 0%, var(--luxury-gold) 100%);
            transform: translateY(-2px);
            box-shadow: 0 8px 20px rgba(212, 175, 55, 0.4);
        }

        /* Responsive Modal */
        @media (max-width: 768px) {
            .premium-modal-container {
                width: 95%;
                margin: 10px;
                max-height: 95vh;
            }

            .premium-modal-header {
                padding: 20px 24px;
            }

            .premium-modal-body {
                padding: 20px 16px;
                max-height: calc(95vh - 140px);
            }

            .premium-modal-footer {
                padding: 16px 20px;
                flex-direction: column;
            }

            .modal-btn {
                justify-content: center;
            }

            .room-info-card {
                padding: 16px;
                flex-direction: column;
                text-align: center;
            }

            .room-info-icon {
                width: 50px;
                height: 50px;
            }

            .delete-warning-section {
                padding: 16px;
                margin-bottom: 16px;
            }

            .delete-consequences {
                padding: 12px;
                margin-bottom: 16px;
            }

            .delete-confirmation-input {
                padding: 16px;
                margin-bottom: 12px;
            }
        }

        @media (max-height: 600px) {
            .premium-modal-container {
                max-height: 95vh;
            }

            .premium-modal-body {
                max-height: calc(95vh - 120px);
                padding: 16px 28px;
            }

            .delete-warning-section,
            .delete-consequences,
            .delete-confirmation-input {
                margin-bottom: 12px;
            }
        }

        /* Premium Delete Modal Styles */
        .delete-modal-header {
            background: linear-gradient(135deg, #DC2626 0%, #EF4444 100%);
            color: var(--luxury-white);
            padding: 24px 28px;
            display: flex;
            align-items: center;
            gap: 16px;
            position: relative;
            flex-shrink: 0;
        }

        .delete-modal-icon-container {
            width: 50px;
            height: 50px;
            background: rgba(255, 255, 255, 0.2);
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.5rem;
        }

        .delete-warning-section {
            background: linear-gradient(135deg, #FEF2F2 0%, #FEE2E2 100%);
            border-radius: 12px;
            padding: 20px;
            border: 1px solid rgba(220, 38, 38, 0.2);
            margin-bottom: 24px;
        }

        .delete-warning-icon {
            width: 60px;
            height: 60px;
            background: linear-gradient(135deg, #DC2626 0%, #EF4444 100%);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            color: var(--luxury-white);
            font-size: 1.5rem;
            margin: 0 auto 16px;
            animation: pulse 2s infinite;
        }

        @keyframes pulse {
            0%, 100% {
                transform: scale(1);
            }
            50% {
                transform: scale(1.05);
            }
        }

        .delete-warning-text {
            text-align: center;
            color: #991B1B;
            font-weight: 600;
            font-size: 1.1rem;
            margin-bottom: 12px;
        }

        .delete-consequences {
            background: linear-gradient(135deg, #FFFBEB 0%, #FEF3C7 100%);
            border-radius: 12px;
            padding: 16px;
            border: 1px solid rgba(245, 158, 11, 0.2);
            margin-bottom: 24px;
        }

        .delete-consequences h5 {
            color: #92400E;
            font-weight: 700;
            margin-bottom: 12px;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .delete-consequences ul {
            margin: 0;
            padding-left: 20px;
            color: #92400E;
        }

        .delete-consequences li {
            margin-bottom: 6px;
            font-weight: 500;
        }

        .delete-confirmation-input {
            background: linear-gradient(135deg, #F8FAFC 0%, #E2E8F0 100%);
            border-radius: 12px;
            padding: 20px;
            border: 1px solid rgba(148, 163, 184, 0.3);
            margin-bottom: 24px;
        }

        .delete-confirmation-label {
            font-weight: 600;
            color: var(--luxury-charcoal);
            margin-bottom: 12px;
            display: block;
        }

        .delete-confirmation-field {
            width: 100%;
            padding: 12px 16px;
            border: 2px solid #E5E7EB;
            border-radius: 8px;
            font-size: 1rem;
            font-weight: 500;
            transition: all 0.3s ease;
        }

        .delete-confirmation-field:focus {
            outline: none;
            border-color: #DC2626;
            box-shadow: 0 0 0 3px rgba(220, 38, 38, 0.1);
        }

        .delete-confirmation-field.valid {
            border-color: #10B981;
            background: #F0FDF4;
        }

        .modal-btn.danger {
            background: linear-gradient(135deg, #DC2626 0%, #EF4444 100%);
            color: var(--luxury-white);
            box-shadow: 0 4px 12px rgba(220, 38, 38, 0.3);
        }

        .modal-btn.danger:hover {
            background: linear-gradient(135deg, #B91C1C 0%, #DC2626 100%);
            transform: translateY(-2px);
            box-shadow: 0 8px 20px rgba(220, 38, 38, 0.4);
        }

        .modal-btn.danger:disabled {
            opacity: 0.5;
            cursor: not-allowed;
            transform: none;
            box-shadow: 0 4px 12px rgba(220, 38, 38, 0.2);
        }

        /* Custom scrollbar for modal body */
        .premium-modal-body::-webkit-scrollbar {
            width: 8px;
        }

        .premium-modal-body::-webkit-scrollbar-track {
            background: #f1f5f9;
            border-radius: 4px;
        }

        .premium-modal-body::-webkit-scrollbar-thumb {
            background: #cbd5e1;
            border-radius: 4px;
        }

        .premium-modal-body::-webkit-scrollbar-thumb:hover {
            background: #94a3b8;
        }

        /* Ensure modal content is properly contained */
        .delete-confirmation-input {
            margin-bottom: 16px; /* Reduced from 24px to save space */
        }

        .delete-consequences {
            margin-bottom: 16px; /* Reduced from 24px to save space */
        }

        /* Premium Room Details Modal Styles */
        .room-details-modal {
            max-width: 900px;
        }

        .room-details-header {
            background: linear-gradient(135deg, var(--luxury-black) 0%, var(--luxury-charcoal) 100%);
            color: var(--luxury-white);
        }

        .room-details-icon {
            background: rgba(212, 175, 55, 0.2);
        }

        .room-details-title {
            color: var(--luxury-white) !important;
            font-weight: 700;
        }

        .room-details-subtitle {
            color: rgba(255, 255, 255, 0.8) !important;
            opacity: 1;
        }

        .room-details-close {
            color: var(--luxury-white);
            background: rgba(255, 255, 255, 0.1);
        }

        .room-details-close:hover {
            background: rgba(255, 255, 255, 0.2);
            color: var(--luxury-white);
        }

        /* Ensure all text in room details header is visible */
        .room-details-header * {
            color: var(--luxury-white) !important;
        }

        .room-details-header .modal-subtitle {
            opacity: 0.8 !important;
        }

        .room-details-header .modal-icon-container {
            background: rgba(212, 175, 55, 0.3);
            color: var(--luxury-white);
        }

        .room-details-body {
            max-height: calc(90vh - 180px);
            overflow-y: auto;
        }

        .room-details-footer {
            border-top: 1px solid #e5e7eb;
        }

        /* Loading State Styles */
        .loading-state {
            text-align: center;
            padding: 40px 30px;
        }

        .loading-spinner {
            display: inline-block;
            position: relative;
            width: 50px;
            height: 50px;
            margin-bottom: 20px;
        }

        .spinner-ring {
            box-sizing: border-box;
            display: block;
            position: absolute;
            width: 40px;
            height: 40px;
            margin: 5px;
            border: 4px solid var(--luxury-gold);
            border-radius: 50%;
            animation: spinner-ring 1.2s cubic-bezier(0.5, 0, 0.5, 1) infinite;
            border-color: var(--luxury-gold) transparent transparent transparent;
        }

        .spinner-ring:nth-child(1) { animation-delay: -0.45s; }
        .spinner-ring:nth-child(2) { animation-delay: -0.3s; }
        .spinner-ring:nth-child(3) { animation-delay: -0.15s; }

        @keyframes spinner-ring {
            0% { transform: rotate(0deg); }
            100% { transform: rotate(360deg); }
        }

        .loading-title {
            font-family: var(--font-display);
            font-size: 1.25rem;
            font-weight: 600;
            color: var(--luxury-charcoal);
            margin-bottom: 6px;
        }

        .loading-subtitle {
            color: #6B7280;
            font-size: 0.9rem;
            margin: 0;
        }

        /* Error State Styles */
        .error-state {
            text-align: center;
            padding: 40px 30px;
        }

        .error-icon {
            width: 60px;
            height: 60px;
            background: linear-gradient(135deg, #EF4444 0%, #DC2626 100%);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto 20px;
            font-size: 1.5rem;
            color: var(--luxury-white);
        }

        .error-title {
            font-family: var(--font-display);
            font-size: 1.25rem;
            font-weight: 600;
            color: var(--luxury-charcoal);
            margin-bottom: 10px;
        }

        .error-message {
            color: #EF4444;
            font-size: 1rem;
            font-weight: 500;
            margin-bottom: 6px;
        }

        .error-subtitle {
            color: #6B7280;
            font-size: 0.875rem;
            margin-bottom: 20px;
        }

        /* Room Details Content Styles */
        .room-details-content {
            padding: 0;
        }

        .room-hero-section {
            position: relative;
            height: 200px;
            background: linear-gradient(135deg, var(--luxury-black) 0%, var(--luxury-charcoal) 100%);
            overflow: hidden;
        }

        .room-hero-image {
            width: 100%;
            height: 100%;
            object-fit: cover;
            opacity: 0.7;
        }

        .room-hero-overlay {
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: linear-gradient(135deg, rgba(26, 26, 26, 0.8) 0%, rgba(45, 45, 45, 0.6) 100%);
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .room-hero-info {
            text-align: center;
            color: var(--luxury-white);
        }

        .room-hero-number {
            font-size: 2.5rem;
            font-weight: 700;
            margin-bottom: 6px;
            text-shadow: 0 2px 4px rgba(0, 0, 0, 0.3);
        }

        .room-hero-category {
            font-size: 1.1rem;
            font-weight: 500;
            opacity: 0.9;
            margin-bottom: 12px;
        }

        .room-hero-price {
            font-size: 1.75rem;
            font-weight: 700;
            color: var(--luxury-gold);
            text-shadow: 0 2px 4px rgba(0, 0, 0, 0.3);
        }

        .room-details-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 24px;
            padding: 24px;
        }

        .room-info-section {
            background: linear-gradient(135deg, #F8FAFC 0%, #E2E8F0 100%);
            border-radius: 12px;
            padding: 20px;
            border: 1px solid rgba(148, 163, 184, 0.2);
        }

        .room-info-title {
            font-family: var(--font-display);
            font-size: 1.1rem;
            font-weight: 600;
            color: var(--luxury-charcoal);
            margin-bottom: 16px;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .room-info-title i {
            width: 20px;
            height: 20px;
            background: linear-gradient(135deg, var(--luxury-gold) 0%, #F59E0B 100%);
            border-radius: 5px;
            display: flex;
            align-items: center;
            justify-content: center;
            color: var(--luxury-white);
            font-size: 0.75rem;
        }

        .room-spec-item {
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 8px 0;
            border-bottom: 1px solid rgba(148, 163, 184, 0.1);
        }

        .room-spec-item:last-child {
            border-bottom: none;
        }

        .room-spec-label {
            font-weight: 500;
            color: #6B7280;
            display: flex;
            align-items: center;
            gap: 6px;
            font-size: 0.9rem;
        }

        .room-spec-value {
            font-weight: 600;
            color: var(--luxury-charcoal);
            font-size: 0.95rem;
        }

        .room-features-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(160px, 1fr));
            gap: 12px;
            margin-top: 12px;
        }

        .room-feature-item {
            background: linear-gradient(135deg, #FFFBEB 0%, #FEF3C7 100%);
            border: 1px solid rgba(212, 175, 55, 0.2);
            border-radius: 10px;
            padding: 12px;
            text-align: center;
            transition: all 0.3s ease;
        }

        .room-feature-item:hover {
            transform: translateY(-1px);
            box-shadow: 0 6px 15px rgba(212, 175, 55, 0.15);
        }

        .room-feature-icon {
            width: 32px;
            height: 32px;
            background: linear-gradient(135deg, var(--luxury-gold) 0%, #F59E0B 100%);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto 8px;
            color: var(--luxury-white);
            font-size: 0.9rem;
        }

        .room-feature-label {
            font-weight: 600;
            color: var(--luxury-charcoal);
            font-size: 0.85rem;
        }

        /* Status Badge in Details */
        .room-status-section {
            grid-column: 1 / -1;
            background: linear-gradient(135deg, #FFFBEB 0%, #FEF3C7 100%);
            border: 1px solid rgba(212, 175, 55, 0.2);
            border-radius: 12px;
            padding: 16px;
            text-align: center;
        }

        .room-status-badge-large {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 8px 16px;
            border-radius: 25px;
            font-weight: 600;
            font-size: 0.95rem;
            margin-bottom: 8px;
        }

        .room-status-badge-large.available {
            background: linear-gradient(135deg, #10B981 0%, #34D399 100%);
            color: var(--luxury-white);
        }

        .room-status-badge-large.maintenance {
            background: linear-gradient(135deg, var(--luxury-gold) 0%, #F59E0B 100%);
            color: var(--luxury-white);
        }

        .room-status-badge-large.out_of_order {
            background: linear-gradient(135deg, #EF4444 0%, #F87171 100%);
            color: var(--luxury-white);
        }

        /* Responsive Design for Room Details */
        @media (max-width: 768px) {
            .room-details-modal {
                width: 95%;
                margin: 10px;
            }

            .room-details-grid {
                grid-template-columns: 1fr;
                gap: 24px;
                padding: 24px 20px;
            }

            .room-hero-number {
                font-size: 2.5rem;
            }

            .room-hero-price {
                font-size: 1.5rem;
            }

            .room-features-grid {
                grid-template-columns: 1fr;
            }
        }
    </style>
</head>
<body class="executive-dashboard premium-accommodations-dashboard">
    <!-- Executive Admin Layout -->
    <div class="executive-sidebar" id="executiveSidebar">
        <div class="sidebar-header">
            <div class="brand-container">
                <div class="brand-icon">
                    <i class="fas fa-crown"></i>
                </div>
                <div class="brand-text">
                    <span class="brand-name">EVITA</span>
                    <span class="brand-tagline">EXECUTIVE</span>
                </div>
            </div>
            <button class="sidebar-toggle" id="sidebarToggle">
                <i class="fas fa-bars"></i>
            </button>
        </div>

        <div class="sidebar-user">
            <div class="user-avatar">
                <img src="../assets/images/admin-avatar.jpg" alt="Admin" onerror="this.style.display='none'; this.nextElementSibling.style.display='flex';">
                <div class="avatar-fallback">
                    <i class="fas fa-user-tie"></i>
                </div>
            </div>
            <div class="user-info">
                <h4 class="user-name"><?php echo $_SESSION['first_name'] . ' ' . $_SESSION['last_name']; ?></h4>
                <p class="user-role">Executive Administrator</p>
                <div class="user-status">
                    <span class="status-indicator"></span>
                    <span class="status-text">Online</span>
                </div>
            </div>
        </div>

        <nav class="sidebar-nav">
            <div class="nav-section">
                <h6 class="nav-section-title">OVERVIEW</h6>
                <ul class="nav-menu">
                    <li class="nav-item">
                        <a href="dashboard.php" class="nav-link">
                            <div class="nav-icon">
                                <i class="fas fa-chart-line"></i>
                            </div>
                            <span class="nav-text">Dashboard</span>
                        </a>
                    </li>
                    <li class="nav-item">
                        <a href="analytics.php" class="nav-link">
                            <div class="nav-icon">
                                <i class="fas fa-chart-pie"></i>
                            </div>
                            <span class="nav-text">Analytics</span>
                        </a>
                    </li>
                </ul>
            </div>

            <div class="nav-section">
                <h6 class="nav-section-title">OPERATIONS</h6>
                <ul class="nav-menu">
                    <li class="nav-item">
                        <a href="bookings.php" class="nav-link">
                            <div class="nav-icon">
                                <i class="fas fa-calendar-check"></i>
                            </div>
                            <span class="nav-text">Reservations</span>
                            <?php
                            $pending_bookings_count = safeQuery("SELECT COUNT(*) as count FROM bookings WHERE booking_status = 'pending'", 'count', 0);
                            if ($pending_bookings_count > 0):
                            ?>
                                <span class="nav-badge"><?php echo $pending_bookings_count; ?></span>
                            <?php endif; ?>
                        </a>
                    </li>
                    <li class="nav-item active">
                        <a href="rooms.php" class="nav-link">
                            <div class="nav-icon">
                                <i class="fas fa-bed"></i>
                            </div>
                            <span class="nav-text">Accommodations</span>
                            <div class="nav-indicator"></div>
                        </a>
                    </li>
                    <li class="nav-item">
                        <a href="guests.php" class="nav-link">
                            <div class="nav-icon">
                                <i class="fas fa-users"></i>
                            </div>
                            <span class="nav-text">Guest Relations</span>
                        </a>
                    </li>
                </ul>
            </div>

            <div class="nav-section">
                <h6 class="nav-section-title">BUSINESS</h6>
                <ul class="nav-menu">
                    <li class="nav-item">
                        <a href="revenue.php" class="nav-link">
                            <div class="nav-icon">
                                <i class="fas fa-brain"></i>
                            </div>
                            <span class="nav-text">Revenue AI</span>
                        </a>
                    </li>
                    <li class="nav-item">
                        <a href="reports.php" class="nav-link">
                            <div class="nav-icon">
                                <i class="fas fa-file-contract"></i>
                            </div>
                            <span class="nav-text">Intelligence Reports</span>
                        </a>
                    </li>
                    <li class="nav-item">
                        <a href="settings.php" class="nav-link">
                            <div class="nav-icon">
                                <i class="fas fa-cog"></i>
                            </div>
                            <span class="nav-text">Settings</span>
                        </a>
                    </li>
                </ul>
            </div>
        </nav>

        <div class="sidebar-footer">
            <div class="quick-actions">
                <a href="../index.php" class="quick-action" title="View Website">
                    <i class="fas fa-external-link-alt"></i>
                </a>
                <a href="../auth/logout.php" class="quick-action logout" title="Sign Out">
                    <i class="fas fa-sign-out-alt"></i>
                </a>
            </div>
        </div>
    </div>

    <!-- Executive Top Bar -->
    <div class="executive-topbar">
        <div class="topbar-left">
            <button class="mobile-sidebar-toggle" id="mobileSidebarToggle">
                <i class="fas fa-bars"></i>
            </button>
            <div class="page-title">
                <h1>Accommodations Management</h1>
                <p>Comprehensive room and accommodation management system</p>
            </div>
        </div>

        <div class="topbar-right">
            <div class="topbar-actions">
                <div class="action-item">
                    <button class="action-btn" id="quickSettingsBtn" title="Quick Settings" data-bs-toggle="dropdown">
                        <i class="fas fa-cog"></i>
                    </button>
                    <div class="dropdown-menu settings-dropdown" id="settingsDropdown">
                        <div class="dropdown-header">
                            <h6>Quick Settings</h6>
                        </div>
                        <div class="dropdown-body" id="settingsList">
                            <div class="setting-item">
                                <div class="setting-info">
                                    <span class="setting-label">Maintenance Mode</span>
                                    <small class="setting-description">Temporarily disable bookings</small>
                                </div>
                                <div class="setting-control">
                                    <label class="toggle-switch">
                                        <input type="checkbox" id="maintenanceMode">
                                        <span class="toggle-slider"></span>
                                    </label>
                                </div>
                            </div>
                            <div class="setting-item">
                                <div class="setting-info">
                                    <span class="setting-label">Email Notifications</span>
                                    <small class="setting-description">Send email alerts for new bookings</small>
                                </div>
                                <div class="setting-control">
                                    <label class="toggle-switch">
                                        <input type="checkbox" id="emailNotifications">
                                        <span class="toggle-slider"></span>
                                    </label>
                                </div>
                            </div>
                        </div>
                        <div class="dropdown-footer">
                            <a href="settings.php" class="view-all-link">Advanced settings</a>
                        </div>
                    </div>
                </div>
            </div>

            <div class="user-menu" id="userMenuToggle">
                <div class="user-avatar-small">
                    <img src="../assets/images/admin-avatar.jpg" alt="Admin" onerror="this.style.display='none'; this.nextElementSibling.style.display='flex';">
                    <div class="avatar-fallback-small">
                        <i class="fas fa-user-tie"></i>
                    </div>
                </div>
                <div class="user-details">
                    <span class="user-name"><?php echo $_SESSION['first_name']; ?></span>
                    <span class="user-role">Administrator</span>
                </div>
                <i class="fas fa-chevron-down dropdown-arrow" id="dropdownArrow"></i>

                <!-- User Dropdown Menu -->
                <div class="user-dropdown" id="userDropdown">
                    <div class="dropdown-header">
                        <div class="dropdown-user-info">
                            <div class="dropdown-avatar">
                                <img src="../assets/images/admin-avatar.jpg" alt="Admin" onerror="this.style.display='none'; this.nextElementSibling.style.display='flex';">
                                <div class="dropdown-avatar-fallback">
                                    <i class="fas fa-user-tie"></i>
                                </div>
                            </div>
                            <div class="dropdown-user-details">
                                <h4><?php echo $_SESSION['first_name'] . ' ' . $_SESSION['last_name']; ?></h4>
                                <p><?php echo $_SESSION['email']; ?></p>
                                <span class="user-badge">Administrator</span>
                            </div>
                        </div>
                    </div>

                    <div class="dropdown-menu-items">
                        <a href="profile.php" class="dropdown-item">
                            <i class="fas fa-user-circle"></i>
                            <span>My Profile</span>
                        </a>
                        <a href="settings.php" class="dropdown-item">
                            <i class="fas fa-cog"></i>
                            <span>Account Settings</span>
                        </a>
                        <a href="notifications.php" class="dropdown-item">
                            <i class="fas fa-bell"></i>
                            <span>Notifications</span>
                        </a>
                        <a href="security.php" class="dropdown-item">
                            <i class="fas fa-shield-alt"></i>
                            <span>Security</span>
                        </a>
                        <div class="dropdown-divider"></div>
                        <a href="../index.php" class="dropdown-item" target="_blank">
                            <i class="fas fa-external-link-alt"></i>
                            <span>View Website</span>
                        </a>
                        <a href="help.php" class="dropdown-item">
                            <i class="fas fa-question-circle"></i>
                            <span>Help & Support</span>
                        </a>
                        <div class="dropdown-divider"></div>
                        <a href="../auth/logout.php" class="dropdown-item logout">
                            <i class="fas fa-sign-out-alt"></i>
                            <span>Sign Out</span>
                        </a>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Executive Main Content -->
    <div class="executive-main">
        <div class="main-content">
            <!-- Rooms Header -->
            <div class="rooms-header">
                <div class="container">
                    <div class="row">
                        <div class="col-12" data-aos="fade-up">
                            <h1 class="rooms-title">
                                <i class="fas fa-bed me-3"></i>
                                Accommodations Management
                            </h1>
                            <p class="rooms-subtitle">
                                Comprehensive room and accommodation management system
                            </p>
                        </div>
                    </div>
                </div>
            </div>

            <div class="container">
                <!-- Statistics Overview -->
                <div class="stats-overview" data-aos="fade-up" data-aos-delay="100">
                    <div class="stat-card-premium total">
                        <div class="stat-icon-premium">
                            <i class="fas fa-door-open"></i>
                        </div>
                        <div class="stat-value-premium"><?php echo number_format($total_rooms); ?></div>
                        <div class="stat-label-premium">Total Rooms</div>
                    </div>

                    <div class="stat-card-premium available">
                        <div class="stat-icon-premium">
                            <i class="fas fa-check-circle"></i>
                        </div>
                        <div class="stat-value-premium"><?php echo number_format($available_rooms); ?></div>
                        <div class="stat-label-premium">Available</div>
                    </div>

                    <div class="stat-card-premium occupied">
                        <div class="stat-icon-premium">
                            <i class="fas fa-user"></i>
                        </div>
                        <div class="stat-value-premium"><?php echo number_format($occupied_rooms); ?></div>
                        <div class="stat-label-premium">Occupied</div>
                    </div>

                    <div class="stat-card-premium maintenance">
                        <div class="stat-icon-premium">
                            <i class="fas fa-tools"></i>
                        </div>
                        <div class="stat-value-premium"><?php echo number_format($maintenance_rooms); ?></div>
                        <div class="stat-label-premium">Maintenance</div>
                    </div>

                    <div class="stat-card-premium out-of-order">
                        <div class="stat-icon-premium">
                            <i class="fas fa-exclamation-triangle"></i>
                        </div>
                        <div class="stat-value-premium"><?php echo number_format($out_of_order_rooms); ?></div>
                        <div class="stat-label-premium">Out of Order</div>
                    </div>

                    <div class="stat-card-premium occupancy">
                        <div class="stat-icon-premium">
                            <i class="fas fa-percentage"></i>
                        </div>
                        <div class="stat-value-premium"><?php echo number_format($occupancy_rate, 1); ?>%</div>
                        <div class="stat-label-premium">Occupancy Rate</div>
                    </div>
                </div>

                <!-- Silicon Valley Premium Search Interface -->
                <div class="silicon-valley-search" data-aos="fade-up" data-aos-delay="200">
                    <!-- Search Command Center -->
                    <div class="search-command-center">
                        <div class="search-hero-section">
                            <div class="search-input-group">
                                <div class="search-icon-container">
                                    <i class="fas fa-search"></i>
                                </div>
                                <input type="text"
                                       class="search-command-input"
                                       id="roomSearch"
                                       placeholder="Search accommodations, categories, features..."
                                       autocomplete="off">
                                <div class="search-actions-inline">
                                    <button class="search-filter-toggle" id="advancedToggle" title="Advanced Filters">
                                        <i class="fas fa-sliders-h"></i>
                                    </button>
                                    <button class="search-export-btn" onclick="exportRooms()" title="Export Data">
                                        <i class="fas fa-download"></i>
                                    </button>
                                </div>
                            </div>
                            <div class="search-meta-bar">
                                <div class="search-results-count">
                                    <span id="searchCount">Showing <?php echo count($rooms); ?> accommodations</span>
                                </div>
                                <div class="search-quick-actions">
                                    <button class="quick-action-btn primary" onclick="addNewRoom()">
                                        <i class="fas fa-plus"></i>
                                        <span>Add Room</span>
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Simple Filter Panel -->
                    <div class="simple-filter-panel" id="filterPanel">
                        <div class="filter-panel-content">
                            <!-- Filter Header -->
                            <div class="filter-panel-header">
                                <h4 class="filter-title">
                                    <i class="fas fa-filter"></i>
                                    Filter Rooms
                                </h4>
                                <button class="filter-close-btn" onclick="closeFilterPanel()">
                                    <i class="fas fa-times"></i>
                                </button>
                            </div>

                            <!-- Filter Sections Container (Scrollable) -->
                            <div class="filter-sections-container">
                                <!-- Room Type Filter -->
                                <div class="filter-section">
                                    <h5 class="filter-section-title">Room Type</h5>
                                    <div class="filter-buttons-grid">
                                    <button class="filter-btn all-rooms-btn active" data-category="" onclick="selectRoomType(this, '')">
                                        <div class="filter-btn-content">
                                            <i class="fas fa-th-large"></i>
                                            <span class="filter-btn-label">All Rooms</span>
                                            <span class="filter-btn-count"><?php echo count($rooms); ?> rooms</span>
                                            <span class="filter-btn-price all-rooms-price">
                                                <?php
                                                $min_price = min(array_map(function($cat) { return $cat['base_price']; }, $room_distribution));
                                                $max_price = max(array_map(function($cat) { return $cat['base_price']; }, $room_distribution));
                                                echo 'GHS ' . number_format($min_price, 0) . '-' . number_format($max_price, 0) . '/night';
                                                ?>
                                            </span>
                                        </div>
                                    </button>
                                    <?php foreach ($room_distribution as $display_name => $cat_data): ?>
                                        <?php
                                        // Enhanced icon mapping with differentiation for all room types
                                        $icon_map = [
                                            'Standard Room' => 'fa-bed',
                                            'Classic Room' => 'fa-bed',
                                            'Superior Room' => 'fa-star',
                                            'Deluxe Room' => 'fa-gem',
                                            'Deluxe Room (Standard)' => 'fa-gem',
                                            'Deluxe Room (Premium)' => 'fa-crown',
                                            'Junior Suite' => 'fa-couch',
                                            'Executive Suite' => 'fa-crown',
                                            'Presidential Suite' => 'fa-chess-king',
                                            'Penthouse Suite' => 'fa-building'
                                        ];

                                        // Fallback icon based on original name or price range
                                        $original_name = $cat_data['original_name'] ?? $display_name;
                                        $icon = $icon_map[$display_name] ?? $icon_map[$original_name] ?? 'fa-door-open';

                                        // Enhanced styling based on price tiers for ALL categories (GHS)
                                        $btn_class = 'filter-btn';
                                        $price_tier_class = '';

                                        if ($cat_data['base_price'] >= 800) {
                                            $btn_class .= ' ultra-luxury-category';  // GHS 800+
                                            $price_tier_class = 'ultra-luxury';
                                        } elseif ($cat_data['base_price'] >= 400) {
                                            $btn_class .= ' premium-category';       // GHS 400-799
                                            $price_tier_class = 'premium';
                                        } elseif ($cat_data['base_price'] >= 250) {
                                            $btn_class .= ' luxury-category';        // GHS 250-399
                                            $price_tier_class = 'luxury';
                                        } elseif ($cat_data['base_price'] >= 150) {
                                            $btn_class .= ' standard-category';      // GHS 150-249
                                            $price_tier_class = 'standard';
                                        } else {
                                            $btn_class .= ' basic-category';         // GHS 0-149
                                            $price_tier_class = 'basic';
                                        }
                                        ?>
                                        <button class="<?php echo $btn_class; ?>" data-category="<?php echo $cat_data['category_id']; ?>" data-price-tier="<?php echo $price_tier_class; ?>" onclick="selectRoomType(this, '<?php echo $cat_data['category_id']; ?>')">
                                            <div class="filter-btn-content">
                                                <i class="fas <?php echo $icon; ?>"></i>
                                                <span class="filter-btn-label"><?php echo htmlspecialchars($display_name); ?></span>
                                                <span class="filter-btn-count"><?php echo $cat_data['count']; ?> rooms</span>
                                                <span class="filter-btn-price" data-tier="<?php echo $price_tier_class; ?>">
                                                    GHS <?php echo number_format($cat_data['base_price'], 0); ?>/night
                                                </span>
                                            </div>
                                        </button>
                                    <?php endforeach; ?>
                                </div>
                            </div>

                            <!-- Room Status Filter -->
                            <div class="filter-section">
                                <h5 class="filter-section-title">Room Status</h5>
                                <div class="status-filter-grid">
                                    <button class="status-filter-btn active" data-status="" onclick="selectRoomStatus(this, '')">
                                        <div class="status-btn-content">
                                            <i class="fas fa-list"></i>
                                            <span class="status-btn-label">All Status</span>
                                            <span class="status-btn-count"><?php echo count($rooms); ?></span>
                                        </div>
                                    </button>
                                    <button class="status-filter-btn" data-status="available" onclick="selectRoomStatus(this, 'available')">
                                        <div class="status-btn-content">
                                            <i class="fas fa-check-circle text-success"></i>
                                            <span class="status-btn-label">Available</span>
                                            <span class="status-btn-count"><?php echo count(array_filter($rooms, function($r) { return $r['maintenance_status'] == 'available'; })); ?></span>
                                        </div>
                                    </button>
                                    <button class="status-filter-btn" data-status="maintenance" onclick="selectRoomStatus(this, 'maintenance')">
                                        <div class="status-btn-content">
                                            <i class="fas fa-tools text-warning"></i>
                                            <span class="status-btn-label">Maintenance</span>
                                            <span class="status-btn-count"><?php echo count(array_filter($rooms, function($r) { return $r['maintenance_status'] == 'maintenance'; })); ?></span>
                                        </div>
                                    </button>
                                    <button class="status-filter-btn" data-status="out_of_order" onclick="selectRoomStatus(this, 'out_of_order')">
                                        <div class="status-btn-content">
                                            <i class="fas fa-exclamation-triangle text-danger"></i>
                                            <span class="status-btn-label">Out of Order</span>
                                            <span class="status-btn-count"><?php echo count(array_filter($rooms, function($r) { return $r['maintenance_status'] == 'out_of_order'; })); ?></span>
                                        </div>
                                    </button>
                                </div>
                            </div>
                            </div>

                            <!-- Active Filters Display (Always Visible at Bottom) -->
                            <div class="active-filters-section" id="activeFiltersSection" style="display: none;">
                                <h5 class="filter-section-title">Active Filters</h5>
                                <div class="active-filters-list" id="activeFiltersList">
                                    <!-- Active filters will be displayed here -->
                                </div>
                                <button class="clear-all-filters-btn" onclick="clearAllFilters()">
                                    <i class="fas fa-times"></i>
                                    Clear All Filters
                                </button>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Premium Rooms Grid -->
                <div class="premium-rooms-container" data-aos="fade-up" data-aos-delay="300">
                    <div class="rooms-grid-header">
                        <h3 class="rooms-grid-title">
                            <i class="fas fa-th-large"></i>
                            Accommodation Portfolio
                        </h3>
                        <div class="rooms-count">
                            Showing <span id="visibleCount"><?php echo count($rooms); ?></span> of <?php echo count($rooms); ?> rooms
                            <?php if ($total_images > 0): ?>
                                <small class="text-muted ms-2">
                                    <i class="fas fa-images"></i> <?php echo $total_images; ?> images • <?php echo $rooms_with_images; ?> rooms with images
                                </small>
                            <?php endif; ?>

                            <!-- Debug Info (remove in production) -->
                            <?php if (isset($_GET['debug'])): ?>
                                <div class="alert alert-info mt-2">
                                    <strong>🏨 Room System Debug Info:</strong><br>
                                    <strong>Total Categories:</strong> <?php echo count($categories); ?><br>
                                    <strong>Total Rooms:</strong> <?php echo count($rooms); ?> | <strong>Unique Room Numbers:</strong> <?php echo count(array_unique(array_map(function($room) { return $room['room_number']; }, $rooms))); ?><br>

                                    <div class="mt-3">
                                        <strong>📊 Room Distribution by Category (Differentiated):</strong><br>
                                        <?php foreach ($room_distribution as $display_name => $data): ?>
                                            <?php
                                            // Get room numbers for this category
                                            $category_rooms = array_filter($rooms, function($room) use ($data) {
                                                return $room['category_id'] == $data['category_id'];
                                            });
                                            $room_numbers = array_map(function($room) { return $room['room_number']; }, $category_rooms);
                                            sort($room_numbers);

                                            // Color coding for different price ranges
                                            $badge_class = 'bg-primary';
                                            if ($data['base_price'] >= 400) {
                                                $badge_class = 'bg-warning';
                                            } elseif ($data['base_price'] >= 300) {
                                                $badge_class = 'bg-info';
                                            } elseif ($data['base_price'] >= 200) {
                                                $badge_class = 'bg-success';
                                            }
                                            ?>
                                            <div class="mb-2">
                                                <span class="badge <?php echo $badge_class; ?> me-2">
                                                    <?php echo $display_name; ?>: <?php echo $data['count']; ?> rooms
                                                    (ID: <?php echo $data['category_id']; ?>, GHS <?php echo number_format($data['base_price'], 0); ?>/night)
                                                </span>
                                                <?php if (isset($data['original_name']) && $data['original_name'] !== $display_name): ?>
                                                    <small class="text-muted">[Original: <?php echo $data['original_name']; ?>]</small>
                                                <?php endif; ?>
                                                <br><small class="text-muted ms-2">Rooms: <?php echo implode(', ', $room_numbers); ?></small>
                                            </div>
                                        <?php endforeach; ?>
                                    </div>

                                    <div class="mt-3">
                                        <strong>🎨 Category Differentiation Legend:</strong><br>
                                        <small class="text-muted">
                                            <span class="badge bg-primary me-1">GHS 0-199</span>
                                            <span class="badge bg-success me-1">GHS 200-299</span>
                                            <span class="badge bg-info me-1">GHS 300-399</span>
                                            <span class="badge bg-warning me-1">GHS 400+</span>
                                            Premium categories
                                        </small>
                                    </div>

                                    <?php if (!empty($duplicate_rooms)): ?>
                                        <div class="alert alert-warning mt-2">
                                            <strong>⚠️ Duplicate Rooms Found:</strong> <?php echo implode(', ', $duplicate_rooms); ?><br>
                                            <a href="?debug=1&manual_cleanup=1" class="btn btn-sm btn-danger mt-2">
                                                <i class="fas fa-broom"></i> Manual Deep Clean
                                            </a>
                                        </div>
                                    <?php else: ?>
                                        <div class="alert alert-success mt-2">
                                            <i class="fas fa-check"></i> No duplicate rooms found - database is clean!
                                        </div>
                                    <?php endif; ?>

                                    <?php if (isset($_GET['cleaned'])): ?>
                                        <div class="alert alert-success mt-2">
                                            <i class="fas fa-check"></i> Automatic cleanup completed!
                                        </div>
                                    <?php endif; ?>

                                    <?php if (isset($_GET['cleanup_done'])): ?>
                                        <div class="alert alert-success mt-2">
                                            <i class="fas fa-check"></i> Manual cleanup completed - all duplicates removed!
                                        </div>
                                    <?php endif; ?>

                                    <div class="mt-3">
                                        <strong>🔍 Search Data Test:</strong><br>
                                        <small class="text-muted">
                                            Sample search data for first few rooms:<br>
                                            <?php
                                            $sample_rooms = array_slice($rooms, 0, 3);
                                            foreach ($sample_rooms as $sample_room) {
                                                $search_terms = [
                                                    $sample_room['room_number'],
                                                    $sample_room['category_name'],
                                                    $sample_room['bed_type'],
                                                    'room ' . $sample_room['room_number'],
                                                    'floor ' . $sample_room['floor_number'],
                                                    $sample_room['maintenance_status'],
                                                    $sample_room['has_balcony'] ? 'balcony' : '',
                                                    $sample_room['has_sea_view'] ? 'sea view' : '',
                                                    $sample_room['room_size'] . 'm2'
                                                ];
                                                $search_data = strtolower(implode(' ', array_filter($search_terms)));
                                                echo '<strong>Room ' . $sample_room['room_number'] . ':</strong> ' . htmlspecialchars($search_data) . '<br>';
                                            }
                                            ?>
                                        </small>
                                    </div>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>

                    <?php if (empty($rooms)): ?>
                    <div class="empty-state-rooms">
                        <div class="empty-state-icon">
                            <i class="fas fa-bed"></i>
                        </div>
                        <h4 class="empty-state-title">No Rooms Available</h4>
                        <p class="empty-state-message">
                            No rooms have been added to the system yet. Start by adding your first accommodation.
                        </p>
                        <div class="empty-state-actions">
                            <button class="premium-btn primary" onclick="addNewRoom()">
                                <i class="fas fa-plus"></i>
                                Add First Room
                            </button>
                        </div>
                    </div>
                    <?php else: ?>
                    <div class="rooms-grid" id="roomsGrid">
                        <?php foreach ($rooms as $index => $room): ?>
                            <div class="premium-room-card room-card"
                                 data-room-id="<?php echo $room['room_id']; ?>"
                                 data-category="<?php echo $room['category_id']; ?>"
                                 data-status="<?php echo $room['maintenance_status']; ?>"
                                 data-search="<?php
                                 // Enhanced search data with more searchable terms
                                 $search_terms = [
                                     $room['room_number'],
                                     $room['category_name'],
                                     $room['bed_type'],
                                     'room ' . $room['room_number'],
                                     'floor ' . $room['floor_number'],
                                     $room['maintenance_status'],
                                     $room['has_balcony'] ? 'balcony' : '',
                                     $room['has_sea_view'] ? 'sea view' : '',
                                     $room['room_size'] . 'm2',
                                     $room['room_size'] . ' m2',
                                     $room['room_size'] . ' square meters',
                                     'available',
                                     'maintenance',
                                     'out of order'
                                 ];
                                 echo strtolower(implode(' ', array_filter($search_terms)));
                                 ?>"
                                 data-aos="fade-up"
                                 data-aos-delay="<?php echo 100 + ($index * 50); ?>">

                                <div class="room-image-container">
                                    <?php
                                    // Determine the best image to display
                                    $image_src = '';
                                    if (!empty($room['primary_image'])) {
                                        // Ensure the path is correct - prepend ../ if it's a relative path
                                        $image_src = (strpos($room['primary_image'], 'http') === 0) 
                                            ? $room['primary_image'] 
                                            : '../' . ltrim($room['primary_image'], '/');
                                    } else {
                                        // Fallback to category-specific default images
                                        $category_lower = strtolower(str_replace(' ', '-', $room['category_name']));
                                        $fallback_images = [
                                            'classic-room' => 'https://images.unsplash.com/photo-1611892440504-42a792e24d32?w=800&h=600&fit=crop&crop=center',
                                            'superior-room' => 'https://images.unsplash.com/photo-1582719478250-c89cae4dc85b?w=800&h=600&fit=crop&crop=center',
                                            'deluxe-room' => 'https://images.unsplash.com/photo-1590490360182-c33d57733427?w=800&h=600&fit=crop&crop=center',
                                            'junior-suite' => 'https://images.unsplash.com/photo-1578683010236-d716f9a3f461?w=800&h=600&fit=crop&crop=center',
                                            'executive-suite' => 'https://images.unsplash.com/photo-1591088398332-8a7791972843?w=800&h=600&fit=crop&crop=center',
                                            'presidential-suite' => 'https://images.unsplash.com/photo-1618773928121-c32242e63f39?w=800&h=600&fit=crop&crop=center',
                                            'penthouse-suite' => 'https://images.unsplash.com/photo-1582719478250-c89cae4dc85b?w=800&h=600&fit=crop&crop=center'
                                        ];
                                        $image_src = $fallback_images[$category_lower] ?? 'https://images.unsplash.com/photo-1611892440504-42a792e24d32?w=800&h=600&fit=crop&crop=center';
                                    }
                                    ?>
                                    <img src="<?php echo $image_src; ?>"
                                         alt="<?php echo $room['category_name']; ?> - Room <?php echo $room['room_number']; ?>"
                                         class="room-image"
                                         onerror="this.src='https://images.unsplash.com/photo-1611892440504-42a792e24d32?w=800&h=600&fit=crop&crop=center';"
                                         loading="lazy">

                                    <!-- Room Number Overlay -->
                                    <div class="room-number-overlay">
                                        <span class="room-number"><?php echo $room['room_number']; ?></span>
                                    </div>
                                </div>

                                <div class="room-content">
                                    <div class="room-header">
                                        <h4 class="room-title">Room <?php echo $room['room_number']; ?></h4>
                                        <h5 class="room-category"><?php echo htmlspecialchars($room['category_name']); ?></h5>
                                    </div>

                                    <div class="room-details">
                                        <div class="room-specs">
                                            <div class="spec-item">
                                                <i class="fas fa-layer-group"></i>
                                                <span class="spec-label">Floor</span>
                                                <span class="spec-value"><?php echo $room['floor_number']; ?></span>
                                            </div>
                                            <div class="spec-item">
                                                <i class="fas fa-expand-arrows-alt"></i>
                                                <span class="spec-label">Size</span>
                                                <span class="spec-value"><?php echo $room['room_size']; ?> m²</span>
                                            </div>
                                            <div class="spec-item">
                                                <i class="fas fa-bed"></i>
                                                <span class="spec-label">Bed</span>
                                                <span class="spec-value"><?php echo htmlspecialchars($room['bed_type']); ?></span>
                                            </div>
                                            <div class="spec-item">
                                                <i class="fas fa-users"></i>
                                                <span class="spec-label">Guests</span>
                                                <span class="spec-value"><?php echo $room['max_occupancy']; ?></span>
                                            </div>
                                        </div>

                                        <div class="room-features">
                                            <?php if ($room['has_balcony']): ?>
                                                <span class="feature-badge">
                                                    <i class="fas fa-door-open"></i>
                                                    Balcony
                                                </span>
                                            <?php endif; ?>
                                            <?php if ($room['has_sea_view']): ?>
                                                <span class="feature-badge">
                                                    <i class="fas fa-water"></i>
                                                    Sea View
                                                </span>
                                            <?php endif; ?>
                                        </div>

                                        <div class="room-price">
                                            <span class="price-amount"><?php echo formatCurrency($room['base_price']); ?></span>
                                            <span class="price-period">/night</span>
                                        </div>
                                    </div>

                                    <div class="room-actions">
                                        <button class="action-btn edit"
                                                onclick="editRoom(<?php echo $room['room_id']; ?>)"
                                                title="Edit Room">
                                            <i class="fas fa-edit"></i>
                                        </button>
                                        <button class="action-btn view"
                                                onclick="viewRoom(<?php echo $room['room_id']; ?>)"
                                                title="View Details">
                                            <i class="fas fa-eye"></i>
                                        </button>
                                        <button class="action-btn maintenance"
                                                onclick="toggleMaintenance(<?php echo $room['room_id']; ?>)"
                                                title="Toggle Maintenance">
                                            <i class="fas fa-tools"></i>
                                        </button>
                                        <button class="action-btn delete"
                                                onclick="deleteRoom(<?php echo $room['room_id']; ?>)"
                                                title="Delete Room">
                                            <i class="fas fa-trash"></i>
                                        </button>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                    <?php endif; ?>

                    <!-- No Results Message -->
                    <div id="noResults" class="empty-state-rooms" style="display: none;">
                        <div class="empty-state-icon">
                            <i class="fas fa-search"></i>
                        </div>
                        <h4 class="empty-state-title">No Rooms Found</h4>
                        <p class="empty-state-message">
                            No rooms match your current filters. Try adjusting your search criteria.
                        </p>
                        <div class="empty-state-actions">
                            <button class="premium-btn secondary" onclick="clearFilters()">
                                <i class="fas fa-undo"></i>
                                Clear Filters
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Populate Rooms Modal -->
    <div class="modal fade" id="populateRoomsModal" tabindex="-1" aria-labelledby="populateRoomsModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-xl">
            <div class="modal-content">
                <div class="modal-header" style="background: linear-gradient(135deg, var(--luxury-black) 0%, var(--luxury-charcoal) 100%); color: var(--luxury-white);">
                    <h5 class="modal-title" id="populateRoomsModalLabel">
                        <i class="fas fa-magic me-2"></i>Populate Luxury Rooms Collection
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="text-center mb-4">
                        <div class="luxury-icon mb-3">
                            <i class="fas fa-crown" style="font-size: 3rem; color: var(--luxury-gold);"></i>
                        </div>
                        <h4>Professional Luxury Room Collection</h4>
                        <p class="text-muted">Add 40+ professionally designed luxury rooms with comprehensive amenities and high-quality images to your hotel system.</p>
                    </div>

                    <!-- Room Categories Preview -->
                    <div class="row mb-4">
                        <div class="col-12">
                            <h5 class="mb-3"><i class="fas fa-building text-primary me-2"></i>Room Categories & Pricing</h5>
                            <div class="row g-3">
                                <div class="col-md-6 col-lg-4">
                                    <div class="card border-0 shadow-sm">
                                        <div class="card-body text-center">
                                            <i class="fas fa-bed text-primary mb-2" style="font-size: 2rem;"></i>
                                            <h6 class="card-title">Classic Rooms</h6>
                                            <p class="card-text text-muted small">10 rooms • GH₵ 1,000/night</p>
                                            <span class="badge bg-light text-dark">City Views</span>
                                        </div>
                                    </div>
                                </div>
                                <div class="col-md-6 col-lg-4">
                                    <div class="card border-0 shadow-sm">
                                        <div class="card-body text-center">
                                            <i class="fas fa-star text-warning mb-2" style="font-size: 2rem;"></i>
                                            <h6 class="card-title">Superior Rooms</h6>
                                            <p class="card-text text-muted small">10 rooms • GH₵ 1,500/night</p>
                                            <span class="badge bg-light text-dark">Sea Views</span>
                                        </div>
                                    </div>
                                </div>
                                <div class="col-md-6 col-lg-4">
                                    <div class="card border-0 shadow-sm">
                                        <div class="card-body text-center">
                                            <i class="fas fa-gem text-info mb-2" style="font-size: 2rem;"></i>
                                            <h6 class="card-title">Deluxe Rooms</h6>
                                            <p class="card-text text-muted small">10 rooms • GH₵ 2,500/night</p>
                                            <span class="badge bg-light text-dark">Jacuzzi</span>
                                        </div>
                                    </div>
                                </div>
                                <div class="col-md-6 col-lg-4">
                                    <div class="card border-0 shadow-sm">
                                        <div class="card-body text-center">
                                            <i class="fas fa-couch text-success mb-2" style="font-size: 2rem;"></i>
                                            <h6 class="card-title">Junior Suites</h6>
                                            <p class="card-text text-muted small">7 rooms • GH₵ 3,500/night</p>
                                            <span class="badge bg-light text-dark">Living Area</span>
                                        </div>
                                    </div>
                                </div>
                                <div class="col-md-6 col-lg-4">
                                    <div class="card border-0 shadow-sm">
                                        <div class="card-body text-center">
                                            <i class="fas fa-crown text-warning mb-2" style="font-size: 2rem;"></i>
                                            <h6 class="card-title">Executive Suites</h6>
                                            <p class="card-text text-muted small">3 rooms • GH₵ 5,000/night</p>
                                            <span class="badge bg-light text-dark">Dining Area</span>
                                        </div>
                                    </div>
                                </div>
                                <div class="col-md-6 col-lg-4">
                                    <div class="card border-0 shadow-sm">
                                        <div class="card-body text-center">
                                            <i class="fas fa-chess-king text-danger mb-2" style="font-size: 2rem;"></i>
                                            <h6 class="card-title">Presidential Suite</h6>
                                            <p class="card-text text-muted small">1 room • GH₵ 8,000/night</p>
                                            <span class="badge bg-light text-dark">Full Kitchen</span>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Features Overview -->
                    <div class="row mb-4">
                        <div class="col-md-6">
                            <h6 class="fw-bold mb-3"><i class="fas fa-star text-warning me-2"></i>What You'll Get:</h6>
                            <ul class="list-unstyled">
                                <li class="mb-2"><i class="fas fa-check text-success me-2"></i><strong>40+ Luxury Rooms</strong> across 7 categories</li>
                                <li class="mb-2"><i class="fas fa-check text-success me-2"></i><strong>200+ Professional Images</strong> (5+ per room)</li>
                                <li class="mb-2"><i class="fas fa-check text-success me-2"></i><strong>Multiple View Types</strong> (Sea, City, Garden, Mountain)</li>
                                <li class="mb-2"><i class="fas fa-check text-success me-2"></i><strong>Comprehensive Amenities</strong> (WiFi, AC, TV, Minibar, etc.)</li>
                                <li class="mb-2"><i class="fas fa-check text-success me-2"></i><strong>Accessibility Options</strong> (Wheelchair accessible, Pet-friendly)</li>
                                <li class="mb-2"><i class="fas fa-check text-success me-2"></i><strong>Professional Descriptions</strong> for each room</li>
                            </ul>
                        </div>
                        <div class="col-md-6">
                            <h6 class="fw-bold mb-3"><i class="fas fa-cogs text-info me-2"></i>Room Features:</h6>
                            <ul class="list-unstyled">
                                <li class="mb-2"><i class="fas fa-wifi text-primary me-2"></i>Free WiFi in all rooms</li>
                                <li class="mb-2"><i class="fas fa-snowflake text-info me-2"></i>Air conditioning</li>
                                <li class="mb-2"><i class="fas fa-tv text-dark me-2"></i>Smart TV with streaming</li>
                                <li class="mb-2"><i class="fas fa-hot-tub text-danger me-2"></i>Jacuzzi in premium rooms</li>
                                <li class="mb-2"><i class="fas fa-door-open text-warning me-2"></i>Private balconies</li>
                                <li class="mb-2"><i class="fas fa-concierge-bell text-success me-2"></i>24/7 room service</li>
                            </ul>
                        </div>
                    </div>

                    <div class="alert alert-info">
                        <i class="fas fa-info-circle me-2"></i>
                        <strong>Professional Setup:</strong> This collection follows 5-star hotel industry standards and includes rooms from Classic to Presidential Suite levels with comprehensive amenities and professional imagery.
                    </div>

                    <div class="alert alert-warning">
                        <i class="fas fa-exclamation-triangle me-2"></i>
                        <strong>Important:</strong> This will add new room categories and rooms to your system. The process may take a few moments to complete.
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">
                        <i class="fas fa-times me-2"></i>Cancel
                    </button>
                    <button type="button" class="btn btn-primary btn-lg" onclick="confirmPopulateRooms()">
                        <i class="fas fa-magic me-2"></i>Add 40+ Luxury Rooms
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- Scripts -->
    <!-- Bootstrap JS -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <!-- AOS Animation Library -->
    <script src="https://unpkg.com/aos@2.3.1/dist/aos.js"></script>
    <!-- Custom JS -->
    <script src="../assets/js/main.js"></script>

    <script>
        // Initialize AOS
        AOS.init({
            duration: 800,
            easing: 'ease-in-out',
            once: true
        });

        // User Menu Dropdown Functionality
        const userMenuToggle = document.getElementById('userMenuToggle');
        const userDropdown = document.getElementById('userDropdown');
        const dropdownArrow = document.getElementById('dropdownArrow');

        if (userMenuToggle && userDropdown && dropdownArrow) {
            userMenuToggle.addEventListener('click', function(e) {
                e.preventDefault();
                e.stopPropagation();

                const isVisible = userDropdown.classList.contains('show');

                if (isVisible) {
                    userDropdown.classList.remove('show');
                    dropdownArrow.style.transform = 'rotate(0deg)';
                } else {
                    userDropdown.classList.add('show');
                    dropdownArrow.style.transform = 'rotate(180deg)';
                }
            });

            document.addEventListener('click', function(e) {
                if (userMenuToggle && userDropdown && !userMenuToggle.contains(e.target)) {
                    userDropdown.classList.remove('show');
                    if (dropdownArrow) {
                        dropdownArrow.style.transform = 'rotate(0deg)';
                    }
                }
            });

            if (userDropdown) {
                userDropdown.addEventListener('click', function(e) {
                    e.stopPropagation();
                });
            }
        }

        // Simple filter panel functions
        let currentCategoryFilter = '';
        let currentStatusFilter = '';

        function selectRoomType(button, categoryId) {
            // Remove active class from all category buttons
            document.querySelectorAll('.filter-btn').forEach(btn => btn.classList.remove('active'));

            // Add active class to clicked button
            button.classList.add('active');

            // Update current filter
            currentCategoryFilter = categoryId;

            // Apply filters immediately
            applyFilters();

            // Update active filters display
            updateActiveFiltersDisplay();
        }

        function selectRoomStatus(button, statusId) {
            // Remove active class from all status buttons
            document.querySelectorAll('.status-filter-btn').forEach(btn => btn.classList.remove('active'));

            // Add active class to clicked button
            button.classList.add('active');

            // Update current filter
            currentStatusFilter = statusId;

            // Apply filters immediately
            applyFilters();

            // Update active filters display
            updateActiveFiltersDisplay();
        }

        function closeFilterPanel() {
            const filterPanel = document.getElementById('filterPanel');
            if (filterPanel) {
                filterPanel.classList.remove('active');
            }
        }

        function clearAllFilters() {
            // Reset filter variables
            currentCategoryFilter = '';
            currentStatusFilter = '';

            // Reset button states
            document.querySelectorAll('.filter-btn').forEach(btn => btn.classList.remove('active'));
            document.querySelectorAll('.status-filter-btn').forEach(btn => btn.classList.remove('active'));

            // Activate "All" buttons
            document.querySelector('.filter-btn[data-category=""]')?.classList.add('active');
            document.querySelector('.status-filter-btn[data-status=""]')?.classList.add('active');

            // Clear search
            const searchInput = document.getElementById('roomSearch');
            if (searchInput) searchInput.value = '';

            // Apply filters
            applyFilters();

            // Update active filters display
            updateActiveFiltersDisplay();
        }

        function updateActiveFiltersDisplay() {
            const activeFiltersSection = document.getElementById('activeFiltersSection');
            const activeFiltersList = document.getElementById('activeFiltersList');

            if (!activeFiltersSection || !activeFiltersList) return;

            // Clear existing active filters
            activeFiltersList.innerHTML = '';

            let hasActiveFilters = false;

            // Add category filter if active
            if (currentCategoryFilter) {
                const categoryBtn = document.querySelector(`.filter-btn[data-category="${currentCategoryFilter}"]`);
                if (categoryBtn) {
                    const categoryName = categoryBtn.querySelector('.filter-btn-label').textContent;
                    const filterTag = document.createElement('div');
                    filterTag.className = 'active-filter-tag';
                    filterTag.innerHTML = `
                        <span>Type: ${categoryName}</span>
                        <i class="fas fa-times" onclick="removeFilter('category')"></i>
                    `;
                    activeFiltersList.appendChild(filterTag);
                    hasActiveFilters = true;
                }
            }

            // Add status filter if active
            if (currentStatusFilter) {
                const statusBtn = document.querySelector(`.status-filter-btn[data-status="${currentStatusFilter}"]`);
                if (statusBtn) {
                    const statusName = statusBtn.querySelector('.status-btn-label').textContent;
                    const filterTag = document.createElement('div');
                    filterTag.className = 'active-filter-tag';
                    filterTag.innerHTML = `
                        <span>Status: ${statusName}</span>
                        <i class="fas fa-times" onclick="removeFilter('status')"></i>
                    `;
                    activeFiltersList.appendChild(filterTag);
                    hasActiveFilters = true;
                }
            }

            // Show/hide active filters section
            activeFiltersSection.style.display = hasActiveFilters ? 'block' : 'none';
        }

        function removeFilter(filterType) {
            if (filterType === 'category') {
                currentCategoryFilter = '';
                document.querySelectorAll('.filter-btn').forEach(btn => btn.classList.remove('active'));
                document.querySelector('.filter-btn[data-category=""]')?.classList.add('active');
            } else if (filterType === 'status') {
                currentStatusFilter = '';
                document.querySelectorAll('.status-filter-btn').forEach(btn => btn.classList.remove('active'));
                document.querySelector('.status-filter-btn[data-status=""]')?.classList.add('active');
            }

            applyFilters();
            updateActiveFiltersDisplay();
        }

        function applyFilters() {
            const searchTerm = document.getElementById('roomSearch')?.value.toLowerCase() || '';
            const roomCards = document.querySelectorAll('.room-card');
            let visibleCount = 0;

            // Debug search functionality
            if (searchTerm) {
                console.log('Search Debug:', {
                    searchTerm: searchTerm,
                    totalCards: roomCards.length
                });
            }

            roomCards.forEach(card => {
                const category = card.dataset.category;
                const status = card.dataset.status;
                const searchData = card.dataset.search;

                const categoryMatch = !currentCategoryFilter || category === currentCategoryFilter;
                const statusMatch = !currentStatusFilter || status === currentStatusFilter;
                const searchMatch = !searchTerm || searchData.includes(searchTerm);

                // Debug individual card matching
                if (searchTerm && searchData.includes(searchTerm)) {
                    console.log('Search Match Found:', {
                        roomNumber: card.querySelector('.room-number')?.textContent,
                        searchTerm: searchTerm,
                        searchData: searchData,
                        categoryMatch: categoryMatch,
                        statusMatch: statusMatch
                    });
                }

                if (categoryMatch && statusMatch && searchMatch) {
                    card.style.display = 'block';
                    visibleCount++;
                } else {
                    card.style.display = 'none';
                }
            });

            // Update visible count
            const visibleCountElement = document.getElementById('visibleCount');
            if (visibleCountElement) {
                visibleCountElement.textContent = visibleCount;
            }

            // Show/hide no results message
            const noResults = document.getElementById('noResults');
            const roomsGrid = document.querySelector('.rooms-grid');
            if (noResults && roomsGrid) {
                if (visibleCount === 0) {
                    noResults.style.display = 'block';
                    roomsGrid.style.display = 'none';
                } else {
                    noResults.style.display = 'none';
                    roomsGrid.style.display = 'grid';
                }
            }
        }

        // Legacy functions for compatibility
        function clearFilters() {
            clearAllFilters();
        }

        function clearAdvancedFilters() {
            clearAllFilters();
        }

        function applyAdvancedFilters() {
            applyFilters();
            closeFilterPanel();
        }

        // Filter functionality (fixed and working)
        function filterRooms() {
            // Get filter values from the advanced panel radio buttons
            const categoryRadio = document.querySelector('input[name="category"]:checked');
            const statusRadio = document.querySelector('input[name="status"]:checked');
            const searchTerm = document.getElementById('roomSearch').value.toLowerCase();

            const categoryFilter = categoryRadio ? categoryRadio.value : '';
            const statusFilter = statusRadio ? statusRadio.value : '';

            const roomCards = document.querySelectorAll('.room-card');
            let visibleCount = 0;

            // Debug: Log first few cards to check data
            if (roomCards.length > 0) {
                console.log('Filter Debug - First card data:', {
                    categoryFilter: categoryFilter,
                    statusFilter: statusFilter,
                    firstCardCategory: roomCards[0].dataset.category,
                    firstCardStatus: roomCards[0].dataset.status
                });
            }

            roomCards.forEach(card => {
                const category = card.dataset.category; // This is category_id
                const status = card.dataset.status;
                const searchData = card.dataset.search;

                // Fix category matching - ensure both are strings for comparison
                const categoryMatch = !categoryFilter || category === categoryFilter;
                const statusMatch = !statusFilter || status === statusFilter;
                const searchMatch = !searchTerm || searchData.includes(searchTerm);

                if (categoryMatch && statusMatch && searchMatch) {
                    card.style.display = 'block';
                    visibleCount++;
                } else {
                    card.style.display = 'none';
                }
            });

            // Update visible count
            const visibleCountElement = document.getElementById('visibleCount');
            if (visibleCountElement) {
                visibleCountElement.textContent = visibleCount;
            }

            // Update search count
            const searchCount = document.getElementById('searchCount');
            if (searchCount) {
                searchCount.textContent = `Showing ${visibleCount} accommodations`;
            }

            // Show/hide no results message
            const noResults = document.getElementById('noResults');
            const roomsGrid = document.querySelector('.rooms-grid');
            if (noResults && roomsGrid) {
                if (visibleCount === 0) {
                    noResults.style.display = 'block';
                    roomsGrid.style.display = 'none';
                } else {
                    noResults.style.display = 'none';
                    roomsGrid.style.display = 'grid';
                }
            }
        }

        function clearFilters() {
            // Reset radio buttons to "All" options
            const allCategoryRadio = document.querySelector('input[name="category"][value=""]');
            const allStatusRadio = document.querySelector('input[name="status"][value=""]');

            if (allCategoryRadio) allCategoryRadio.checked = true;
            if (allStatusRadio) allStatusRadio.checked = true;

            // Clear search input
            document.getElementById('roomSearch').value = '';

            // Apply filters
            filterRooms();
        }

        // Simple filter panel functionality
        const advancedToggle = document.getElementById('advancedToggle');
        const filterPanel = document.getElementById('filterPanel');

        // Ensure panel is hidden on page load
        if (filterPanel) {
            filterPanel.classList.remove('active');
        }

        // Toggle filter panel
        if (advancedToggle && filterPanel) {
            advancedToggle.addEventListener('click', function(e) {
                e.preventDefault();
                e.stopPropagation();

                // Toggle the panel
                filterPanel.classList.toggle('active');
            });
        }

        // Close filter panel when clicking outside
        document.addEventListener('click', function(e) {
            if (filterPanel && !filterPanel.contains(e.target) && !advancedToggle?.contains(e.target)) {
                filterPanel.classList.remove('active');
            }
        });

        // ESC key to close filter panel
        document.addEventListener('keydown', function(e) {
            if (e.key === 'Escape' && filterPanel && filterPanel.classList.contains('active')) {
                filterPanel.classList.remove('active');
            }
        });

        // Remove duplicate functions - using the ones defined above

        // Real-time search functionality
        document.getElementById('roomSearch').addEventListener('input', function() {
            applyFilters(); // Use the new filter function
        });

        // Initialize filter system on page load
        document.addEventListener('DOMContentLoaded', function() {
            // Set initial active states
            document.querySelector('.filter-btn[data-category=""]')?.classList.add('active');
            document.querySelector('.status-filter-btn[data-status=""]')?.classList.add('active');

            // Apply initial filters
            applyFilters();
        });

        // Room Management Functions

        // Edit Room Function
        function editRoom(roomId) {
            console.log('Edit Room:', roomId);

            // Show loading state
            const editBtn = document.querySelector(`button[onclick="editRoom(${roomId})"]`);
            let originalHTML = '';
            if (editBtn) {
                originalHTML = editBtn.innerHTML;
                editBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i>';
                editBtn.disabled = true;
            }

            // Open edit modal directly (avoid redirect that causes logout)
            openEditRoomModal(roomId).finally(() => {
                // Restore button
                if (editBtn) {
                    editBtn.innerHTML = originalHTML;
                    editBtn.disabled = false;
                }
            });
        }

        // View Room Details Function
        function viewRoom(roomId) {
            console.log('View Room Details:', roomId);

            // Show loading state
            const viewBtn = document.querySelector(`button[onclick="viewRoom(${roomId})"]`);
            let originalHTML = '';
            if (viewBtn) {
                originalHTML = viewBtn.innerHTML;
                viewBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i>';
                viewBtn.disabled = true;
            }

            // Open room details modal
            openRoomDetailsModal(roomId).finally(() => {
                // Restore button
                if (viewBtn) {
                    viewBtn.innerHTML = originalHTML;
                    viewBtn.disabled = false;
                }
            });
        }

        // Toggle Maintenance Function
        function toggleMaintenance(roomId) {
            console.log('Toggle Maintenance:', roomId);

            // Find the room data to show current status
            const roomCard = document.querySelector(`[data-room-id="${roomId}"]`);
            let currentStatus = 'unknown';
            let roomNumber = 'Unknown';

            if (roomCard) {
                // Get status from data attribute
                currentStatus = roomCard.getAttribute('data-status') || 'unknown';

                // Get room number from the room-number span
                const roomNumberElement = roomCard.querySelector('.room-number');
                if (roomNumberElement) {
                    roomNumber = roomNumberElement.textContent.trim();
                }
            }

            // Determine what the new status will be
            let newStatus = '';
            let statusMessage = '';

            switch (currentStatus) {
                case 'available':
                    newStatus = 'maintenance';
                    statusMessage = 'This will mark the room as <strong>Under Maintenance</strong>';
                    break;
                case 'maintenance':
                    newStatus = 'out_of_order';
                    statusMessage = 'This will mark the room as <strong>Out of Order</strong>';
                    break;
                case 'out_of_order':
                    newStatus = 'available';
                    statusMessage = 'This will mark the room as <strong>Available</strong>';
                    break;
                default:
                    newStatus = 'available';
                    statusMessage = 'This will mark the room as <strong>Available</strong>';
            }

            // Show premium confirmation modal
            showMaintenanceConfirmationModal(roomId, roomNumber, currentStatus, newStatus, statusMessage);
        }

        // Premium Maintenance Confirmation Modal
        function showMaintenanceConfirmationModal(roomId, roomNumber, currentStatus, newStatus, statusMessage) {
            // Create modal HTML
            const modalHTML = `
                <div class="premium-modal-overlay" id="maintenanceModal">
                    <div class="premium-modal-container">
                        <div class="premium-modal-header">
                            <div class="modal-icon-container">
                                <i class="fas fa-tools"></i>
                            </div>
                            <h3 class="modal-title">Toggle Room Maintenance</h3>
                            <button class="modal-close-btn" onclick="closeMaintenanceModal()">
                                <i class="fas fa-times"></i>
                            </button>
                        </div>

                        <div class="premium-modal-body">
                            <div class="room-info-section">
                                <div class="room-info-card">
                                    <div class="room-info-icon">
                                        <i class="fas fa-door-open"></i>
                                    </div>
                                    <div class="room-info-details">
                                        <h4>Room ${roomNumber}</h4>
                                        <p class="current-status">
                                            Current Status: <span class="status-indicator ${currentStatus}">${formatStatusText(currentStatus)}</span>
                                        </p>
                                    </div>
                                </div>
                            </div>

                            <div class="status-change-section">
                                <div class="status-change-arrow">
                                    <i class="fas fa-arrow-down"></i>
                                </div>
                                <div class="new-status-info">
                                    <p class="change-message">${statusMessage}</p>
                                </div>
                            </div>

                            <div class="confirmation-message">
                                <p>Are you sure you want to proceed with this status change?</p>
                            </div>
                        </div>

                        <div class="premium-modal-footer">
                            <button class="modal-btn secondary" onclick="closeMaintenanceModal()">
                                <i class="fas fa-times"></i>
                                Cancel
                            </button>
                            <button class="modal-btn primary" onclick="confirmMaintenanceToggle(${roomId})">
                                <i class="fas fa-check"></i>
                                Confirm Change
                            </button>
                        </div>
                    </div>
                </div>
            `;

            // Add modal to page
            document.body.insertAdjacentHTML('beforeend', modalHTML);

            // Show modal with animation
            setTimeout(() => {
                document.getElementById('maintenanceModal').classList.add('show');
            }, 10);
        }

        // Close maintenance modal
        function closeMaintenanceModal() {
            const modal = document.getElementById('maintenanceModal');
            if (modal) {
                modal.classList.remove('show');
                setTimeout(() => {
                    modal.remove();
                }, 300);
            }
        }

        // Format status text for display
        function formatStatusText(status) {
            switch (status) {
                case 'available': return 'Available';
                case 'maintenance': return 'Under Maintenance';
                case 'out_of_order': return 'Out of Order';
                default: return 'Unknown';
            }
        }

        // Confirm maintenance toggle (called from modal)
        function confirmMaintenanceToggle(roomId) {
            // Close modal first
            closeMaintenanceModal();

            // Show loading state
            const maintenanceBtn = document.querySelector(`button[onclick="toggleMaintenance(${roomId})"]`);
            let originalHTML = '';
            if (maintenanceBtn) {
                originalHTML = maintenanceBtn.innerHTML;
                maintenanceBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i>';
                maintenanceBtn.disabled = true;
            }

            // Send AJAX request to toggle maintenance
            console.log('Sending toggle maintenance request for room:', roomId);
            fetch('ajax/toggle-maintenance.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                },
                body: JSON.stringify({ room_id: roomId })
            })
            .then(response => {
                console.log('Toggle maintenance response status:', response.status);
                if (!response.ok) {
                    throw new Error(`HTTP error! status: ${response.status}`);
                }
                return response.json();
            })
            .then(data => {
                console.log('Toggle maintenance response data:', data);
                if (data.success) {
                    // Show success message
                    showNotification(`Room status changed from ${formatStatusText(data.old_status)} to ${formatStatusText(data.new_status)}!`, 'success');

                    // Refresh the page to show updated status
                    setTimeout(() => {
                        window.location.reload();
                    }, 1500);
                } else {
                    // Show detailed error message including debug info if available
                    let errorMessage = data.message || 'Unknown error';
                    if (data.debug) {
                        errorMessage += ' (Debug: ' + data.debug + ')';
                        console.error('Debug info:', data.debug);
                    }
                    showNotification('Error updating maintenance status: ' + errorMessage, 'error');

                    // Restore button
                    if (maintenanceBtn) {
                        maintenanceBtn.innerHTML = originalHTML;
                        maintenanceBtn.disabled = false;
                    }
                }
            })
            .catch(error => {
                console.error('Error:', error);
                showNotification('Error updating maintenance status: ' + error.message, 'error');

                // Restore button
                if (maintenanceBtn) {
                    maintenanceBtn.innerHTML = originalHTML;
                    maintenanceBtn.disabled = false;
                }
            });
        }



        // Delete Room Function
        function deleteRoom(roomId) {
            console.log('Delete Room:', roomId);

            // Find the room data to show in confirmation
            const roomCard = document.querySelector(`[data-room-id="${roomId}"]`);
            let roomNumber = 'Unknown';
            let roomCategory = 'Unknown';

            if (roomCard) {
                const roomNumberElement = roomCard.querySelector('.room-number');
                if (roomNumberElement) {
                    roomNumber = roomNumberElement.textContent.trim();
                }

                const roomCategoryElement = roomCard.querySelector('.room-category');
                if (roomCategoryElement) {
                    roomCategory = roomCategoryElement.textContent.trim();
                }
            }

            // Show premium delete confirmation modal
            showDeleteConfirmationModal(roomId, roomNumber, roomCategory);
        }

        // Premium Delete Confirmation Modal
        function showDeleteConfirmationModal(roomId, roomNumber, roomCategory) {
            // Create modal HTML
            const modalHTML = `
                <div class="premium-modal-overlay" id="deleteModal">
                    <div class="premium-modal-container">
                        <div class="delete-modal-header">
                            <div class="delete-modal-icon-container">
                                <i class="fas fa-trash-alt"></i>
                            </div>
                            <h3 class="modal-title">Delete Room Permanently</h3>
                            <button class="modal-close-btn" onclick="closeDeleteModal()">
                                <i class="fas fa-times"></i>
                            </button>
                        </div>

                        <div class="premium-modal-body">
                            <div class="room-info-section">
                                <div class="room-info-card">
                                    <div class="room-info-icon">
                                        <i class="fas fa-door-open"></i>
                                    </div>
                                    <div class="room-info-details">
                                        <h4>Room ${roomNumber}</h4>
                                        <p class="current-status">
                                            Category: <span class="status-indicator">${roomCategory}</span>
                                        </p>
                                    </div>
                                </div>
                            </div>

                            <div class="delete-warning-section">
                                <div class="delete-warning-icon">
                                    <i class="fas fa-exclamation-triangle"></i>
                                </div>
                                <div class="delete-warning-text">
                                    ⚠️ This action cannot be undone!
                                </div>
                                <p style="text-align: center; color: #991B1B; margin: 0;">
                                    You are about to permanently delete this room from the system.
                                </p>
                            </div>

                            <div class="delete-consequences">
                                <h5>
                                    <i class="fas fa-info-circle"></i>
                                    What will happen:
                                </h5>
                                <ul>
                                    <li>Room will be permanently removed from the system</li>
                                    <li>All room images and amenities will be deleted</li>
                                    <li>Historical bookings will be preserved but unlinked</li>
                                    <li>Active bookings will prevent deletion</li>
                                </ul>
                            </div>

                            <div class="delete-confirmation-input">
                                <label class="delete-confirmation-label">
                                    Type "DELETE ${roomNumber}" to confirm:
                                </label>
                                <input
                                    type="text"
                                    class="delete-confirmation-field"
                                    id="deleteConfirmationInput"
                                    placeholder="Type DELETE ${roomNumber}"
                                    autocomplete="off"
                                >
                            </div>
                        </div>

                        <div class="premium-modal-footer">
                            <button class="modal-btn secondary" onclick="closeDeleteModal()">
                                <i class="fas fa-times"></i>
                                Cancel
                            </button>
                            <button class="modal-btn danger" id="confirmDeleteBtn" onclick="confirmRoomDeletion(${roomId}, '${roomNumber}')" disabled>
                                <i class="fas fa-trash-alt"></i>
                                Delete Room
                            </button>
                        </div>
                    </div>
                </div>
            `;

            // Add modal to page
            document.body.insertAdjacentHTML('beforeend', modalHTML);

            // Set up confirmation input validation
            const confirmationInput = document.getElementById('deleteConfirmationInput');
            const confirmDeleteBtn = document.getElementById('confirmDeleteBtn');
            const expectedText = `DELETE ${roomNumber}`;

            confirmationInput.addEventListener('input', function() {
                const inputValue = this.value.trim();
                if (inputValue === expectedText) {
                    this.classList.add('valid');
                    confirmDeleteBtn.disabled = false;
                } else {
                    this.classList.remove('valid');
                    confirmDeleteBtn.disabled = true;
                }
            });

            // Show modal with animation
            setTimeout(() => {
                document.getElementById('deleteModal').classList.add('show');
                confirmationInput.focus();
            }, 10);
        }

        // Close delete modal
        function closeDeleteModal() {
            const modal = document.getElementById('deleteModal');
            if (modal) {
                modal.classList.remove('show');
                setTimeout(() => {
                    modal.remove();
                }, 300);
            }
        }

        // Confirm room deletion (called from modal)
        function confirmRoomDeletion(roomId, roomNumber) {
            // Close modal first
            closeDeleteModal();

            // Show loading state
            const deleteBtn = document.querySelector(`button[onclick="deleteRoom(${roomId})"]`);
            let originalHTML = '';
            if (deleteBtn) {
                originalHTML = deleteBtn.innerHTML;
                deleteBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i>';
                deleteBtn.disabled = true;
            }

            // Send AJAX request to delete room
            console.log('Sending delete request for room:', roomId);
            fetch('ajax/delete-room.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                },
                body: JSON.stringify({ room_id: roomId })
            })
            .then(response => {
                console.log('Delete room response status:', response.status);
                if (!response.ok) {
                    throw new Error(`HTTP error! status: ${response.status}`);
                }
                return response.json();
            })
            .then(data => {
                console.log('Delete room response data:', data);
                if (data.success) {
                    // Show success message
                    showNotification(`Room ${data.room_number || roomNumber} deleted successfully!`, 'success');

                    // Remove the room card with animation
                    const roomCard = document.querySelector(`[data-room-id="${roomId}"]`);
                    if (roomCard) {
                        roomCard.style.transition = 'all 0.5s ease';
                        roomCard.style.transform = 'scale(0.8)';
                        roomCard.style.opacity = '0';

                        setTimeout(() => {
                            roomCard.remove();

                            // Check if there are any rooms left
                            const remainingRooms = document.querySelectorAll('.premium-room-card');
                            if (remainingRooms.length === 0) {
                                // Show empty state
                                const roomsGrid = document.querySelector('.rooms-grid');
                                if (roomsGrid) {
                                    roomsGrid.innerHTML = `
                                        <div class="empty-state">
                                            <div class="empty-icon">
                                                <i class="fas fa-bed"></i>
                                            </div>
                                            <h3>No Rooms Available</h3>
                                            <p>All rooms have been deleted. Add new rooms to get started.</p>
                                            <a href="#" class="premium-btn" data-bs-toggle="modal" data-bs-target="#populateRoomsModal">
                                                <i class="fas fa-plus"></i>
                                                Add Rooms
                                            </a>
                                        </div>
                                    `;
                                }
                            }

                            // Update room count
                            updateRoomCount();
                        }, 500);
                    } else {
                        // Fallback: reload page if card not found
                        setTimeout(() => {
                            window.location.reload();
                        }, 1500);
                    }
                } else {
                    showNotification('Error deleting room: ' + (data.message || 'Unknown error'), 'error');

                    // Restore button
                    if (deleteBtn) {
                        deleteBtn.innerHTML = originalHTML;
                        deleteBtn.disabled = false;
                    }
                }
            })
            .catch(error => {
                console.error('Error:', error);
                showNotification('Error deleting room', 'error');

                // Restore button
                if (deleteBtn) {
                    deleteBtn.innerHTML = originalHTML;
                    deleteBtn.disabled = false;
                }
            });
        }

        // Supporting Functions

        // Show Notification Function
        function showNotification(message, type = 'info') {
            // Remove existing notifications
            const existingNotifications = document.querySelectorAll('.notification-toast');
            existingNotifications.forEach(notification => notification.remove());

            // Create notification element
            const notification = document.createElement('div');
            notification.className = `notification-toast notification-${type}`;
            notification.innerHTML = `
                <div class="notification-content">
                    <i class="fas ${type === 'success' ? 'fa-check-circle' : type === 'error' ? 'fa-exclamation-circle' : 'fa-info-circle'}"></i>
                    <span>${message}</span>
                    <button class="notification-close" onclick="this.parentElement.parentElement.remove()">
                        <i class="fas fa-times"></i>
                    </button>
                </div>
            `;

            // Add to page
            document.body.appendChild(notification);

            // Auto remove after 5 seconds
            setTimeout(() => {
                if (notification.parentElement) {
                    notification.remove();
                }
            }, 5000);
        }

        // Open Premium Room Details Modal
        function openRoomDetailsModal(roomId) {
            return new Promise((resolve, reject) => {
                // Create premium modal if it doesn't exist
                let modal = document.getElementById('roomDetailsModal');
                if (!modal) {
                    modal = document.createElement('div');
                    modal.id = 'roomDetailsModal';
                    modal.className = 'premium-modal-overlay';
                    modal.innerHTML = `
                        <div class="premium-modal-container room-details-modal">
                            <div class="premium-modal-header room-details-header">
                                <div class="modal-header-left">
                                    <div class="modal-icon-container room-details-icon">
                                        <i class="fas fa-door-open"></i>
                                    </div>
                                    <div class="modal-title-section">
                                        <h3 class="modal-title room-details-title">Room Details</h3>
                                        <p class="modal-subtitle room-details-subtitle">Comprehensive room information</p>
                                    </div>
                                </div>
                                <button class="modal-close-btn room-details-close" onclick="closeRoomDetailsModal()">
                                    <i class="fas fa-times"></i>
                                </button>
                            </div>

                            <div class="premium-modal-body room-details-body" id="roomDetailsContent">
                                <div class="loading-state">
                                    <div class="loading-spinner">
                                        <div class="spinner-ring"></div>
                                        <div class="spinner-ring"></div>
                                        <div class="spinner-ring"></div>
                                    </div>
                                    <h4 class="loading-title">Loading Room Details</h4>
                                    <p class="loading-subtitle">Please wait while we fetch the room information...</p>
                                </div>
                            </div>

                            <div class="premium-modal-footer room-details-footer">
                                <button class="modal-btn secondary" onclick="closeRoomDetailsModal()">
                                    <i class="fas fa-times"></i>
                                    Close
                                </button>
                                <button class="modal-btn primary" onclick="editRoom(${roomId})">
                                    <i class="fas fa-edit"></i>
                                    Edit Room
                                </button>
                            </div>
                        </div>
                    `;
                    document.body.appendChild(modal);
                }

                // Reset content to loading state
                document.getElementById('roomDetailsContent').innerHTML = `
                    <div class="loading-state">
                        <div class="loading-spinner">
                            <div class="spinner-ring"></div>
                            <div class="spinner-ring"></div>
                            <div class="spinner-ring"></div>
                        </div>
                        <h4 class="loading-title">Loading Room Details</h4>
                        <p class="loading-subtitle">Please wait while we fetch the room information...</p>
                    </div>
                `;

                // Show premium modal with animation
                setTimeout(() => {
                    modal.classList.add('show');
                }, 10);

                // Load room details
                fetch(`ajax/get-room-details.php?id=${roomId}`)
                    .then(response => {
                        if (!response.ok) {
                            throw new Error(`HTTP error! status: ${response.status}`);
                        }
                        return response.json();
                    })
                    .then(data => {
                        if (data.success) {
                            document.getElementById('roomDetailsContent').innerHTML = data.html;
                            resolve(data);
                        } else {
                            const errorHTML = `
                                <div class="error-state">
                                    <div class="error-icon">
                                        <i class="fas fa-exclamation-triangle"></i>
                                    </div>
                                    <h4 class="error-title">Failed to Load Room Details</h4>
                                    <p class="error-message">${data.message || 'Unknown error occurred'}</p>
                                    <button class="modal-btn primary" onclick="openRoomDetailsModal(${roomId})">
                                        <i class="fas fa-refresh"></i>
                                        Try Again
                                    </button>
                                </div>
                            `;
                            document.getElementById('roomDetailsContent').innerHTML = errorHTML;
                            reject(new Error(data.message || 'Unknown error'));
                        }
                    })
                    .catch(error => {
                        console.error('Error:', error);
                        const errorHTML = `
                            <div class="error-state">
                                <div class="error-icon">
                                    <i class="fas fa-exclamation-triangle"></i>
                                </div>
                                <h4 class="error-title">Connection Error</h4>
                                <p class="error-message">${error.message}</p>
                                <p class="error-subtitle">Please check if the server is running and try again.</p>
                                <button class="modal-btn primary" onclick="openRoomDetailsModal(${roomId})">
                                    <i class="fas fa-refresh"></i>
                                    Retry
                                </button>
                            </div>
                        `;
                        document.getElementById('roomDetailsContent').innerHTML = errorHTML;
                        reject(error);
                    });
            });
        }

        // Close Room Details Modal
        function closeRoomDetailsModal() {
            const modal = document.getElementById('roomDetailsModal');
            if (modal) {
                modal.classList.remove('show');
                setTimeout(() => {
                    modal.remove();
                }, 300);
            }
        }

        // Update Room Count
        function updateRoomCount() {
            const visibleCards = document.querySelectorAll('.room-card:not([style*="display: none"])');
            const visibleCountElement = document.getElementById('visibleCount');
            if (visibleCountElement) {
                visibleCountElement.textContent = visibleCards.length;
            }
        }

        // Edit Room Modal with Inline Form
        function openEditRoomModal(roomId) {
            return new Promise((resolve, reject) => {
                // Create edit modal if it doesn't exist
                let modal = document.getElementById('editRoomModal');
                if (!modal) {
                    modal = document.createElement('div');
                    modal.id = 'editRoomModal';
                    modal.className = 'modal fade';
                    modal.dataset.roomId = roomId; // Store room ID for easy access
                    modal.innerHTML = `
                        <div class="modal-dialog modal-xl">
                            <div class="modal-content premium-modal-content">
                                <div class="modal-body p-0" id="editRoomContent">
                                    <div class="text-center p-5">
                                        <div class="loading-spinner">
                                            <i class="fas fa-spinner fa-spin fa-3x text-primary mb-3"></i>
                                            <h5 class="text-primary">Loading Room Data</h5>
                                            <p class="text-muted">Please wait while we fetch the room information...</p>
                                        </div>
                                    </div>
                                </div>
                                <!-- Modal footer will be replaced by wizard navigation -->
                            </div>
                        </div>
                    `;
                    document.body.appendChild(modal);
                }

                // Show modal
                const bsModal = new bootstrap.Modal(modal);
                bsModal.show();

                // Load room data for editing
                console.log('Loading room data for room ID:', roomId);
                fetch(`ajax/get-room-edit-data.php?id=${roomId}`)
                    .then(response => {
                        console.log('Response status:', response.status);
                        console.log('Response headers:', response.headers.get('content-type'));

                        if (!response.ok) {
                            throw new Error(`HTTP error! status: ${response.status}`);
                        }

                        // Get response text first to debug
                        return response.text();
                    })
                    .then(text => {
                        console.log('Raw response:', text);

                        // Try to parse as JSON
                        try {
                            const data = JSON.parse(text);
                            console.log('Parsed JSON data:', data);

                            if (data.success && data.room && data.categories) {
                                console.log('✅ Room data loaded successfully');
                                console.log('Room data:', data.room);
                                console.log('Categories:', data.categories);

                                // Generate and display the wizard form
                                const formHTML = generateEditForm(data.room, data.categories);
                                document.getElementById('editRoomContent').innerHTML = formHTML;

                                // Initialize wizard
                                currentStep = 1;
                                updateNavigationButtons();

                                // Load step-specific content
                                loadStepContent(1);

                                resolve(data);
                            } else {
                                console.error('Invalid data structure:', data);
                                throw new Error(data.message || 'Invalid response structure');
                            }
                        } catch (jsonError) {
                            console.error('JSON parse error:', jsonError);
                            console.error('Response text that failed to parse:', text);

                            // Show the actual response in the error
                            throw new Error(`Invalid JSON response. Server returned: ${text.substring(0, 200)}...`);
                        }
                    })
                    .catch(error => {
                        console.error('Error loading room data:', error);
                        document.getElementById('editRoomContent').innerHTML = `
                            <div class="alert alert-danger">
                                <i class="fas fa-exclamation-triangle"></i>
                                <strong>Error loading room data:</strong><br>
                                ${error.message}
                                <br><br>
                                <small class="text-muted">
                                    <strong>Troubleshooting:</strong><br>
                                    1. Check if the server is running<br>
                                    2. Verify database connection<br>
                                    3. Check browser console for details<br>
                                    4. Try refreshing the page
                                </small>
                                <br><br>
                                <div class="d-flex gap-2 flex-wrap">
                                    <button class="btn btn-sm btn-info" onclick="testRoomFunctions()">
                                        <i class="fas fa-bug"></i> Test Endpoints
                                    </button>
                                    <button class="btn btn-sm btn-secondary" onclick="checkSessionStatus()">
                                        <i class="fas fa-user-check"></i> Check Session
                                    </button>
                                    <button class="btn btn-sm btn-warning" onclick="loadFallbackEditForm(${roomId})">
                                        <i class="fas fa-edit"></i> Try Basic Edit
                                    </button>
                                </div>
                            </div>
                        `;
                        reject(error);
                    });
            });
        }

        // Fallback Edit Form (extracts data from current page)
        function loadFallbackEditForm(roomId) {
            console.log('Loading fallback edit form for room:', roomId);

            // Find the room card on the page
            const roomCard = document.querySelector(`[data-category][onclick*="${roomId}"]`)?.closest('.room-card');
            if (!roomCard) {
                document.getElementById('editRoomContent').innerHTML = `
                    <div class="alert alert-warning">
                        <i class="fas fa-exclamation-triangle"></i>
                        Could not find room data on the current page. Please refresh and try again.
                    </div>
                `;
                return;
            }

            // Extract room data from the card
            const roomNumber = roomCard.querySelector('.room-number')?.textContent || '';
            const roomTitle = roomCard.querySelector('.room-title')?.textContent || '';
            const roomCategory = roomCard.querySelector('.room-category')?.textContent || '';
            const roomPrice = roomCard.querySelector('.price-amount')?.textContent || '';
            const roomSize = roomCard.querySelector('.spec-value')?.textContent || '';

            // Extract price number (remove currency symbols)
            const priceMatch = roomPrice.match(/[\d,]+/);
            const price = priceMatch ? priceMatch[0].replace(',', '') : '0';

            // Extract room number from title
            const numberMatch = roomTitle.match(/\d+/) || roomNumber.match(/\d+/);
            const extractedRoomNumber = numberMatch ? numberMatch[0] : '';

            // Create basic edit form with extracted data
            const fallbackForm = `
                <div class="alert alert-info mb-3">
                    <i class="fas fa-info-circle"></i>
                    <strong>Basic Edit Mode</strong><br>
                    Using data extracted from the current page. Some fields may need manual entry.
                </div>

                <form id="editRoomForm">
                    <div class="row">
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label for="edit_room_number" class="form-label">Room Number *</label>
                                <input type="text" class="form-control" id="edit_room_number" name="room_number"
                                       value="${extractedRoomNumber}" required>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label for="edit_category_id" class="form-label">Category *</label>
                                <select class="form-select" id="edit_category_id" name="category_id" required>
                                    <option value="1">Standard Room</option>
                                    <option value="2">Deluxe Room</option>
                                    <option value="3">Executive Suite</option>
                                    <option value="4">Presidential Suite</option>
                                </select>
                                <small class="text-muted">Current: ${roomCategory}</small>
                            </div>
                        </div>
                    </div>

                    <div class="row">
                        <div class="col-md-4">
                            <div class="mb-3">
                                <label for="edit_floor_number" class="form-label">Floor Number</label>
                                <input type="number" class="form-control" id="edit_floor_number" name="floor_number"
                                       value="1" min="1">
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="mb-3">
                                <label for="edit_room_size" class="form-label">Room Size (m²)</label>
                                <input type="number" class="form-control" id="edit_room_size" name="room_size"
                                       value="45" step="0.1" min="0">
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="mb-3">
                                <label for="edit_max_occupancy" class="form-label">Max Occupancy</label>
                                <input type="number" class="form-control" id="edit_max_occupancy" name="max_occupancy"
                                       value="2" min="1">
                            </div>
                        </div>
                    </div>

                    <div class="row">
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label for="edit_bed_type" class="form-label">Bed Type</label>
                                <select class="form-select" id="edit_bed_type" name="bed_type">
                                    <option value="Single">Single</option>
                                    <option value="Double">Double</option>
                                    <option value="Queen" selected>Queen</option>
                                    <option value="King">King</option>
                                    <option value="Twin">Twin</option>
                                </select>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label for="edit_base_price" class="form-label">Base Price (GHS)</label>
                                <input type="number" class="form-control" id="edit_base_price" name="base_price"
                                       value="${price}" step="0.01" min="0">
                                <small class="text-muted">Current: ${roomPrice}</small>
                            </div>
                        </div>
                    </div>

                    <div class="row">
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label for="edit_maintenance_status" class="form-label">Status</label>
                                <select class="form-select" id="edit_maintenance_status" name="maintenance_status">
                                    <option value="available" selected>Available</option>
                                    <option value="maintenance">Maintenance</option>
                                    <option value="out_of_order">Out of Order</option>
                                </select>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label class="form-label">Features</label>
                                <div class="d-flex gap-3">
                                    <div class="form-check">
                                        <input class="form-check-input" type="checkbox" id="edit_has_balcony" name="has_balcony">
                                        <label class="form-check-label" for="edit_has_balcony">Balcony</label>
                                    </div>
                                    <div class="form-check">
                                        <input class="form-check-input" type="checkbox" id="edit_has_sea_view" name="has_sea_view">
                                        <label class="form-check-label" for="edit_has_sea_view">Sea View</label>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="alert alert-warning">
                        <i class="fas fa-exclamation-triangle"></i>
                        <strong>Note:</strong> This is a basic edit form. Please verify all values before saving.
                        Some data may need to be entered manually due to server connectivity issues.
                    </div>
                </form>
            `;

            document.getElementById('editRoomContent').innerHTML = fallbackForm;
            document.getElementById('saveRoomBtn').disabled = false;

            console.log('Fallback form loaded with extracted data:', {
                roomNumber: extractedRoomNumber,
                category: roomCategory,
                price: price
            });
        }

        // Generate Premium Edit Wizard HTML
        function generateEditForm(room, categories) {
            return `
                <div class="premium-wizard-container">
                    <!-- Wizard Header Section -->
                    <div class="wizard-header-section">
                        <div class="room-preview-card">
                            <div class="room-preview-icon">
                                <i class="fas fa-door-open"></i>
                            </div>
                            <div class="room-preview-info">
                                <h5 class="room-preview-title">Room ${room.room_number}</h5>
                                <p class="room-preview-category">${room.category_name || 'Standard Room'}</p>
                                <div class="room-preview-price">GHS ${parseFloat(room.base_price || 0).toLocaleString()}/night</div>
                            </div>
                            <div class="room-preview-status">
                                <span class="status-indicator status-${room.maintenance_status}">${room.maintenance_status?.replace('_', ' ').toUpperCase()}</span>
                            </div>
                        </div>

                        <!-- Wizard Progress Steps -->
                        <div class="wizard-progress">
                            <div class="wizard-step active" data-step="1">
                                <div class="step-circle">
                                    <i class="fas fa-info-circle"></i>
                                </div>
                                <span class="step-label">Basic Info</span>
                            </div>
                            <div class="wizard-step" data-step="2">
                                <div class="step-circle">
                                    <i class="fas fa-images"></i>
                                </div>
                                <span class="step-label">Images</span>
                            </div>
                            <div class="wizard-step" data-step="3">
                                <div class="step-circle">
                                    <i class="fas fa-star"></i>
                                </div>
                                <span class="step-label">Features</span>
                            </div>
                            <div class="wizard-step" data-step="4">
                                <div class="step-circle">
                                    <i class="fas fa-check"></i>
                                </div>
                                <span class="step-label">Review</span>
                            </div>
                        </div>
                    </div>

                    <form id="editRoomForm" class="premium-wizard-form">
                        <!-- Step 1: Basic Information -->
                        <div class="wizard-step-content active" id="step-1">
                            <div class="step-header">
                                <h4 class="step-title">
                                    <i class="fas fa-info-circle me-2"></i>
                                    Basic Room Information
                                </h4>
                                <p class="step-description">Configure the essential details for this room</p>
                            </div>

                            <div class="form-grid">
                                <div class="form-group premium-input-group">
                                    <label for="edit_room_number" class="premium-label">
                                        <i class="fas fa-hashtag label-icon"></i>
                                        Room Number
                                        <span class="required-indicator">*</span>
                                    </label>
                                    <input type="text" class="premium-input" id="edit_room_number" name="room_number"
                                           value="${room.room_number}" required placeholder="e.g., 101, 205A">
                                    <div class="input-border"></div>
                                </div>

                                <div class="form-group premium-select-group">
                                    <label for="edit_category_id" class="premium-label">
                                        <i class="fas fa-tag label-icon"></i>
                                        Room Category
                                        <span class="required-indicator">*</span>
                                    </label>
                                    <div class="premium-select-wrapper">
                                        <select class="premium-select" id="edit_category_id" name="category_id" required>
                                            ${categories.map(cat =>
                                                `<option value="${cat.category_id}" ${cat.category_id == room.category_id ? 'selected' : ''}>
                                                    ${cat.category_name}
                                                </option>`
                                            ).join('')}
                                        </select>
                                        <i class="fas fa-chevron-down select-arrow"></i>
                                    </div>
                                </div>
                            </div>

                            <div class="form-grid three-column">
                                <div class="form-group premium-input-group">
                                    <label for="edit_floor_number" class="premium-label">
                                        <i class="fas fa-building label-icon"></i>
                                        Floor Number
                                    </label>
                                    <input type="number" class="premium-input" id="edit_floor_number" name="floor_number"
                                           value="${room.floor_number}" min="1" placeholder="1-50">
                                    <div class="input-border"></div>
                                </div>

                                <div class="form-group premium-input-group">
                                    <label for="edit_room_size" class="premium-label">
                                        <i class="fas fa-expand-arrows-alt label-icon"></i>
                                        Room Size
                                    </label>
                                    <div class="input-with-unit">
                                        <input type="number" class="premium-input" id="edit_room_size" name="room_size"
                                               value="${room.room_size}" step="0.1" min="0" placeholder="45.5">
                                        <span class="input-unit">m²</span>
                                    </div>
                                    <div class="input-border"></div>
                                </div>

                                <div class="form-group premium-input-group">
                                    <label for="edit_max_occupancy" class="premium-label">
                                        <i class="fas fa-users label-icon"></i>
                                        Max Guests
                                    </label>
                                    <input type="number" class="premium-input" id="edit_max_occupancy" name="max_occupancy"
                                           value="${room.max_occupancy}" min="1" max="20" placeholder="2-8">
                                    <div class="input-border"></div>
                                </div>
                            </div>

                            <div class="form-grid">
                                <div class="form-group premium-select-group">
                                    <label for="edit_bed_type" class="premium-label">
                                        <i class="fas fa-bed label-icon"></i>
                                        Bed Configuration
                                    </label>
                                    <div class="premium-select-wrapper">
                                        <select class="premium-select" id="edit_bed_type" name="bed_type">
                                            <option value="Single" ${room.bed_type === 'Single' ? 'selected' : ''}>Single Bed</option>
                                            <option value="Double" ${room.bed_type === 'Double' ? 'selected' : ''}>Double Bed</option>
                                            <option value="Queen" ${room.bed_type === 'Queen' ? 'selected' : ''}>Queen Bed</option>
                                            <option value="King" ${room.bed_type === 'King' ? 'selected' : ''}>King Bed</option>
                                            <option value="Twin" ${room.bed_type === 'Twin' ? 'selected' : ''}>Twin Beds</option>
                                        </select>
                                        <i class="fas fa-chevron-down select-arrow"></i>
                                    </div>
                                </div>

                                <div class="form-group premium-input-group">
                                    <label for="edit_base_price" class="premium-label">
                                        <i class="fas fa-money-bill-wave label-icon"></i>
                                        Nightly Rate
                                    </label>
                                    <div class="input-with-unit">
                                        <span class="input-currency">GHS</span>
                                        <input type="number" class="premium-input price-input" id="edit_base_price" name="base_price"
                                               value="${room.base_price}" step="0.01" min="0" placeholder="250.00">
                                    </div>
                                    <div class="input-border"></div>
                                </div>
                            </div>
                        </div>

                        <!-- Step 2: Image Management -->
                        <div class="wizard-step-content" id="step-2">
                            <div class="step-header">
                                <h4 class="step-title">
                                    <i class="fas fa-images me-2"></i>
                                    Room Image Gallery
                                </h4>
                                <p class="step-description">Upload and manage high-quality images for this room</p>
                            </div>

                            <!-- Current Images Display -->
                            <div class="current-images-section">
                                <h6 class="section-subtitle">
                                    <i class="fas fa-photo-video me-2"></i>
                                    Current Images
                                </h6>
                                <div class="current-images-grid" id="currentImagesGrid">
                                    <!-- Current images will be loaded here -->
                                    <div class="loading-images">
                                        <i class="fas fa-spinner fa-spin"></i>
                                        <span>Loading current images...</span>
                                    </div>
                                </div>
                            </div>

                            <!-- Image Upload Section -->
                            <div class="image-upload-section">
                                <h6 class="section-subtitle">
                                    <i class="fas fa-cloud-upload-alt me-2"></i>
                                    Add New Images
                                </h6>

                                <div class="upload-area" id="imageUploadArea">
                                    <div class="upload-dropzone">
                                        <div class="upload-icon">
                                            <i class="fas fa-cloud-upload-alt"></i>
                                        </div>
                                        <h5 class="upload-title">Drop images here or click to browse</h5>
                                        <p class="upload-description">
                                            Upload high-quality room images (JPG, PNG, WebP)<br>
                                            Maximum file size: 5MB per image
                                        </p>
                                        <input type="file" id="roomImageInput" multiple accept="image/*" class="upload-input">
                                        <button type="button" class="btn btn-primary upload-btn" onclick="document.getElementById('roomImageInput').click()">
                                            <i class="fas fa-plus me-2"></i>Select Images
                                        </button>
                                    </div>
                                </div>

                                <!-- Upload Progress -->
                                <div class="upload-progress-section" id="uploadProgressSection" style="display: none;">
                                    <h6 class="section-subtitle">
                                        <i class="fas fa-upload me-2"></i>
                                        Upload Progress
                                    </h6>
                                    <div class="upload-progress-list" id="uploadProgressList">
                                        <!-- Upload progress items will appear here -->
                                    </div>
                                </div>

                                <!-- New Images Preview -->
                                <div class="new-images-section" id="newImagesSection" style="display: none;">
                                    <h6 class="section-subtitle">
                                        <i class="fas fa-eye me-2"></i>
                                        New Images Preview
                                    </h6>
                                    <div class="new-images-grid" id="newImagesGrid">
                                        <!-- New image previews will appear here -->
                                    </div>
                                </div>
                            </div>

                            <!-- Image Management Tips -->
                            <div class="image-tips">
                                <div class="tip-card">
                                    <i class="fas fa-lightbulb tip-icon"></i>
                                    <div class="tip-content">
                                        <h6 class="tip-title">Image Guidelines</h6>
                                        <ul class="tip-list">
                                            <li>Use high-resolution images (minimum 1200x800px)</li>
                                            <li>Include main room view, bathroom, balcony, and amenities</li>
                                            <li>Ensure good lighting and professional composition</li>
                                            <li>Set one image as primary for room listings</li>
                                        </ul>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Step 3: Features & Amenities -->
                        <div class="wizard-step-content" id="step-3">
                            <div class="step-header">
                                <h4 class="step-title">
                                    <i class="fas fa-star me-2"></i>
                                    Features & Amenities
                                </h4>
                                <p class="step-description">Configure room features and operational status</p>
                            </div>

                            <!-- Room Status -->
                            <div class="feature-section">
                                <h6 class="section-subtitle">
                                    <i class="fas fa-cog me-2"></i>
                                    Room Status
                                </h6>
                                <div class="form-group premium-select-group">
                                    <label for="edit_maintenance_status" class="premium-label">
                                        <i class="fas fa-tools label-icon"></i>
                                        Current Status
                                    </label>
                                    <div class="premium-select-wrapper">
                                        <select class="premium-select" id="edit_maintenance_status" name="maintenance_status">
                                            <option value="available" ${room.maintenance_status === 'available' ? 'selected' : ''}>✅ Available for Booking</option>
                                            <option value="maintenance" ${room.maintenance_status === 'maintenance' ? 'selected' : ''}>🔧 Under Maintenance</option>
                                            <option value="out_of_order" ${room.maintenance_status === 'out_of_order' ? 'selected' : ''}>❌ Out of Order</option>
                                        </select>
                                        <i class="fas fa-chevron-down select-arrow"></i>
                                    </div>
                                </div>
                            </div>

                            <!-- Premium Features -->
                            <div class="feature-section">
                                <h6 class="section-subtitle">
                                    <i class="fas fa-sparkles me-2"></i>
                                    Premium Features
                                </h6>
                                <div class="premium-features">
                                    <div class="feature-toggle">
                                        <input type="checkbox" class="feature-checkbox" id="edit_has_balcony" name="has_balcony"
                                               ${room.has_balcony ? 'checked' : ''}>
                                        <label for="edit_has_balcony" class="feature-label">
                                            <div class="feature-icon">
                                                <i class="fas fa-door-open"></i>
                                            </div>
                                            <div class="feature-text">
                                                <span class="feature-name">Private Balcony</span>
                                                <span class="feature-desc">Outdoor space with seating area</span>
                                            </div>
                                        </label>
                                    </div>

                                    <div class="feature-toggle">
                                        <input type="checkbox" class="feature-checkbox" id="edit_has_sea_view" name="has_sea_view"
                                               ${room.has_sea_view ? 'checked' : ''}>
                                        <label for="edit_has_sea_view" class="feature-label">
                                            <div class="feature-icon">
                                                <i class="fas fa-water"></i>
                                            </div>
                                            <div class="feature-text">
                                                <span class="feature-name">Ocean View</span>
                                                <span class="feature-desc">Panoramic sea and coastline views</span>
                                            </div>
                                        </label>
                                    </div>

                                    <div class="feature-toggle">
                                        <input type="checkbox" class="feature-checkbox" id="edit_has_wifi" name="has_wifi" checked>
                                        <label for="edit_has_wifi" class="feature-label">
                                            <div class="feature-icon">
                                                <i class="fas fa-wifi"></i>
                                            </div>
                                            <div class="feature-text">
                                                <span class="feature-name">High-Speed WiFi</span>
                                                <span class="feature-desc">Complimentary wireless internet</span>
                                            </div>
                                        </label>
                                    </div>

                                    <div class="feature-toggle">
                                        <input type="checkbox" class="feature-checkbox" id="edit_has_ac" name="has_ac" checked>
                                        <label for="edit_has_ac" class="feature-label">
                                            <div class="feature-icon">
                                                <i class="fas fa-snowflake"></i>
                                            </div>
                                            <div class="feature-text">
                                                <span class="feature-name">Air Conditioning</span>
                                                <span class="feature-desc">Climate control system</span>
                                            </div>
                                        </label>
                                    </div>

                                    <div class="feature-toggle">
                                        <input type="checkbox" class="feature-checkbox" id="edit_has_minibar" name="has_minibar">
                                        <label for="edit_has_minibar" class="feature-label">
                                            <div class="feature-icon">
                                                <i class="fas fa-glass-martini"></i>
                                            </div>
                                            <div class="feature-text">
                                                <span class="feature-name">Mini Bar</span>
                                                <span class="feature-desc">Stocked refreshment center</span>
                                            </div>
                                        </label>
                                    </div>

                                    <div class="feature-toggle">
                                        <input type="checkbox" class="feature-checkbox" id="edit_has_safe" name="has_safe">
                                        <label for="edit_has_safe" class="feature-label">
                                            <div class="feature-icon">
                                                <i class="fas fa-lock"></i>
                                            </div>
                                            <div class="feature-text">
                                                <span class="feature-name">In-Room Safe</span>
                                                <span class="feature-desc">Secure storage for valuables</span>
                                            </div>
                                        </label>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Step 4: Review & Confirm -->
                        <div class="wizard-step-content" id="step-4">
                            <div class="step-header">
                                <h4 class="step-title">
                                    <i class="fas fa-check me-2"></i>
                                    Review & Confirm Changes
                                </h4>
                                <p class="step-description">Review all changes before saving to the system</p>
                            </div>

                            <div class="review-sections">
                                <!-- Basic Information Review -->
                                <div class="review-section">
                                    <h6 class="review-title">
                                        <i class="fas fa-info-circle me-2"></i>
                                        Basic Information
                                    </h6>
                                    <div class="review-grid">
                                        <div class="review-item">
                                            <span class="review-label">Room Number:</span>
                                            <span class="review-value" id="review-room-number">${room.room_number}</span>
                                        </div>
                                        <div class="review-item">
                                            <span class="review-label">Category:</span>
                                            <span class="review-value" id="review-category">${room.category_name}</span>
                                        </div>
                                        <div class="review-item">
                                            <span class="review-label">Floor:</span>
                                            <span class="review-value" id="review-floor">${room.floor_number}</span>
                                        </div>
                                        <div class="review-item">
                                            <span class="review-label">Size:</span>
                                            <span class="review-value" id="review-size">${room.room_size} m²</span>
                                        </div>
                                        <div class="review-item">
                                            <span class="review-label">Max Guests:</span>
                                            <span class="review-value" id="review-occupancy">${room.max_occupancy}</span>
                                        </div>
                                        <div class="review-item">
                                            <span class="review-label">Bed Type:</span>
                                            <span class="review-value" id="review-bed">${room.bed_type}</span>
                                        </div>
                                        <div class="review-item">
                                            <span class="review-label">Nightly Rate:</span>
                                            <span class="review-value" id="review-price">GHS ${room.base_price}</span>
                                        </div>
                                        <div class="review-item">
                                            <span class="review-label">Status:</span>
                                            <span class="review-value" id="review-status">${room.maintenance_status}</span>
                                        </div>
                                    </div>
                                </div>

                                <!-- Images Review -->
                                <div class="review-section">
                                    <h6 class="review-title">
                                        <i class="fas fa-images me-2"></i>
                                        Image Gallery
                                    </h6>
                                    <div class="review-images" id="review-images">
                                        <div class="review-images-summary">
                                            <span id="review-images-count">Loading...</span>
                                        </div>
                                    </div>
                                </div>

                                <!-- Features Review -->
                                <div class="review-section">
                                    <h6 class="review-title">
                                        <i class="fas fa-star me-2"></i>
                                        Features & Amenities
                                    </h6>
                                    <div class="review-features" id="review-features">
                                        <!-- Features will be populated by JavaScript -->
                                    </div>
                                </div>
                            </div>

                            <!-- Confirmation -->
                            <div class="confirmation-section">
                                <div class="confirmation-card">
                                    <i class="fas fa-exclamation-triangle confirmation-icon"></i>
                                    <h6 class="confirmation-title">Confirm Changes</h6>
                                    <p class="confirmation-text">
                                        Please review all information above. Once you save these changes,
                                        the room will be updated in the system and available for booking
                                        with the new configuration.
                                    </p>
                                    <div class="form-check confirmation-check">
                                        <input class="form-check-input" type="checkbox" id="confirmChanges" required>
                                        <label class="form-check-label" for="confirmChanges">
                                            I have reviewed all changes and confirm they are correct
                                        </label>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Wizard Navigation -->
                        <div class="wizard-navigation">
                            <button type="button" class="btn btn-outline-secondary btn-lg wizard-btn" id="prevBtn" onclick="changeStep(-1)" style="display: none;">
                                <i class="fas fa-arrow-left me-2"></i>Previous
                            </button>
                            <button type="button" class="btn btn-primary btn-lg wizard-btn" id="nextBtn" onclick="changeStep(1)">
                                Next<i class="fas fa-arrow-right ms-2"></i>
                            </button>
                            <button type="button" class="btn btn-success btn-lg wizard-btn" id="finishBtn" onclick="finishWizard()" style="display: none;">
                                <i class="fas fa-save me-2"></i>Save All Changes
                            </button>
                        </div>
                    </form>
                </div>
            `;
        }

        // Save Room Changes
        function saveRoomChanges(roomId) {
            const form = document.getElementById('editRoomForm');
            const formData = new FormData(form);

            // Convert FormData to JSON
            const data = {
                room_id: roomId,
                room_number: formData.get('room_number'),
                category_id: parseInt(formData.get('category_id')),
                floor_number: parseInt(formData.get('floor_number')),
                room_size: parseFloat(formData.get('room_size')),
                max_occupancy: parseInt(formData.get('max_occupancy')),
                bed_type: formData.get('bed_type'),
                base_price: parseFloat(formData.get('base_price')),
                maintenance_status: formData.get('maintenance_status'),
                has_balcony: document.getElementById('edit_has_balcony').checked ? 1 : 0,
                has_sea_view: document.getElementById('edit_has_sea_view').checked ? 1 : 0
            };

            // Show loading state
            const saveBtn = document.getElementById('saveRoomBtn');
            const originalHTML = saveBtn.innerHTML;
            saveBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Saving...';
            saveBtn.disabled = true;

            // Send update request
            console.log('Sending room update data:', data);
            fetch('ajax/update-room.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                },
                body: JSON.stringify(data)
            })
            .then(response => {
                console.log('Update response status:', response.status);
                if (!response.ok) {
                    throw new Error(`HTTP error! status: ${response.status}`);
                }
                return response.text();
            })
            .then(text => {
                console.log('Update response text:', text);
                try {
                    const result = JSON.parse(text);
                    console.log('Update response parsed:', result);
                    return result;
                } catch (jsonError) {
                    console.error('JSON parse error in update:', jsonError);
                    throw new Error(`Invalid JSON response: ${text.substring(0, 200)}...`);
                }
            })
            .then(result => {
                if (result.success) {
                    showNotification('Room updated successfully!', 'success');

                    // Close modal
                    const modal = bootstrap.Modal.getInstance(document.getElementById('editRoomModal'));
                    modal.hide();

                    // Refresh page to show changes
                    setTimeout(() => {
                        window.location.reload();
                    }, 1500);
                } else {
                    throw new Error(result.message || 'Failed to update room');
                }
            })
            .catch(error => {
                console.error('Error updating room:', error);
                showNotification('Error updating room: ' + error.message, 'error');

                // Restore button
                saveBtn.innerHTML = originalHTML;
                saveBtn.disabled = false;
            });
        }

        // Room management functions
        function addNewRoom() {
            window.location.href = 'room-wizard.php';
        }

        function populateRooms() {
            // Show the professional modal instead of basic confirm
            try {
                const modalElement = document.getElementById('populateRoomsModal');
                if (modalElement) {
                    const modal = new bootstrap.Modal(modalElement);
                    modal.show();
                } else {
                    console.error('Modal element not found');
                    // Fallback to direct navigation
                    if (confirm('This will add 40+ luxury rooms with professional images to your system.\n\nAre you sure you want to populate the database with luxury rooms?')) {
                        window.location.href = 'populate-rooms.php';
                    }
                }
            } catch (error) {
                console.error('Error showing modal:', error);
                // Fallback to direct navigation
                if (confirm('This will add 40+ luxury rooms with professional images to your system.\n\nAre you sure you want to populate the database with luxury rooms?')) {
                    window.location.href = 'populate-rooms.php';
                }
            }
        }

        function confirmPopulateRooms() {
            // Close modal and redirect to populate rooms page
            const modal = bootstrap.Modal.getInstance(document.getElementById('populateRoomsModal'));
            modal.hide();

            // Show loading state
            const loadingToast = document.createElement('div');
            loadingToast.className = 'toast-container position-fixed top-0 end-0 p-3';
            loadingToast.innerHTML = `
                <div class="toast show" role="alert">
                    <div class="toast-header">
                        <i class="fas fa-magic text-primary me-2"></i>
                        <strong class="me-auto">Populating Rooms</strong>
                    </div>
                    <div class="toast-body">
                        Adding luxury rooms to your system...
                    </div>
                </div>
            `;
            document.body.appendChild(loadingToast);

            // Redirect after a short delay
            setTimeout(() => {
                window.location.href = 'populate-rooms.php';
            }, 1000);
        }

        function importRooms() {
            alert('CSV Import functionality coming soon!\n\nThis feature will allow you to import rooms from a CSV file with all room details and image URLs.');
        }

        // Debug function to test all endpoints
        function testRoomFunctions() {
            console.log('🔧 Testing room management endpoints...');

            // First test basic AJAX functionality
            console.log('📡 Testing basic AJAX...');
            fetch('ajax/test-endpoint.php')
                .then(response => response.json())
                .then(data => {
                    console.log('✅ Basic AJAX test:', data);

                    // Now test room-specific endpoints
                    testRoomEndpoints();
                })
                .catch(error => {
                    console.error('❌ Basic AJAX test failed:', error);
                    showNotification('AJAX endpoints are not accessible. Check server configuration.', 'error');
                });
        }

        function testRoomEndpoints() {
            console.log('🏨 Testing room management endpoints...');

            // Test if AJAX endpoints are accessible
            const endpoints = [
                { url: 'ajax/get-room-details.php?id=1', name: 'Get Room Details' },
                { url: 'ajax/get-room-edit-data.php?id=1', name: 'Get Room Edit Data' },
                { url: 'ajax/toggle-maintenance.php', name: 'Toggle Maintenance', method: 'POST' },
                { url: 'ajax/update-room.php', name: 'Update Room', method: 'POST' },
                { url: 'ajax/delete-room.php', name: 'Delete Room', method: 'POST' }
            ];

            endpoints.forEach(endpoint => {
                const method = endpoint.method || 'GET';
                const testOptions = method === 'POST' ?
                    { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: '{}' } :
                    { method: 'GET' };

                fetch(endpoint.url, testOptions)
                    .then(response => {
                        const status = response.ok ? '✅' : '❌';
                        console.log(`${status} ${endpoint.name}: ${response.status} ${response.statusText}`);
                        return response.text();
                    })
                    .then(text => {
                        try {
                            const data = JSON.parse(text);
                            console.log(`   Response:`, data);
                        } catch (e) {
                            console.log(`   Raw response (first 100 chars):`, text.substring(0, 100));
                        }
                    })
                    .catch(error => {
                        console.error(`❌ ${endpoint.name}: Error - ${error.message}`);
                    });
            });

            // Show results in notification
            setTimeout(() => {
                showNotification('Endpoint testing completed. Check browser console for detailed results.', 'info');
            }, 2000);
        }

        // Session debugging function
        function checkSessionStatus() {
            console.log('🔐 Checking session status...');
            fetch('ajax/test-endpoint.php')
                .then(response => response.json())
                .then(data => {
                    console.log('📊 Session Debug Info:', data);

                    if (!data.session_active) {
                        showNotification('Session expired. Please refresh the page and log in again.', 'error');
                    } else if (data.user_type === 'not_set' && data.user_role === 'not_set' && data.user_role_alt === 'not_set') {
                        showNotification('Session missing role information. Some functions may not work.', 'warning');
                        console.warn('⚠️ Session missing role. Available session data:', data.session_debug);
                    } else {
                        const userType = data.user_type || data.user_role || data.user_role_alt;
                        console.log('✅ Session is valid. User type:', userType);

                        if (userType !== 'admin') {
                            showNotification(`Warning: Current user type is "${userType}". Admin access required for room management.`, 'warning');
                        }
                    }
                })
                .catch(error => {
                    console.error('❌ Session check failed:', error);
                    showNotification('Unable to verify session status.', 'error');
                });
        }

        // Wizard functionality
        let currentStep = 1;
        const totalSteps = 4;

        function changeStep(direction) {
            const newStep = currentStep + direction;

            if (newStep < 1 || newStep > totalSteps) {
                return;
            }

            // Validate current step before proceeding
            if (direction > 0 && !validateCurrentStep()) {
                return;
            }

            // Hide current step
            document.getElementById(`step-${currentStep}`).classList.remove('active');
            document.querySelector(`.wizard-step[data-step="${currentStep}"]`).classList.remove('active');

            // Mark current step as completed if moving forward
            if (direction > 0) {
                document.querySelector(`.wizard-step[data-step="${currentStep}"]`).classList.add('completed');
            }

            // Show new step
            currentStep = newStep;
            document.getElementById(`step-${currentStep}`).classList.add('active');
            document.querySelector(`.wizard-step[data-step="${currentStep}"]`).classList.add('active');

            // Update navigation buttons
            updateNavigationButtons();

            // Load step-specific content
            loadStepContent(currentStep);
        }

        function validateCurrentStep() {
            switch (currentStep) {
                case 1:
                    // Validate basic information
                    const roomNumber = document.getElementById('edit_room_number').value.trim();
                    const categoryId = document.getElementById('edit_category_id').value;

                    if (!roomNumber) {
                        showNotification('Please enter a room number', 'error');
                        return false;
                    }
                    if (!categoryId) {
                        showNotification('Please select a room category', 'error');
                        return false;
                    }
                    break;
                case 2:
                    // Image step - no validation required
                    break;
                case 3:
                    // Features step - no validation required
                    break;
            }
            return true;
        }

        function updateNavigationButtons() {
            const prevBtn = document.getElementById('prevBtn');
            const nextBtn = document.getElementById('nextBtn');
            const finishBtn = document.getElementById('finishBtn');

            // Show/hide previous button
            prevBtn.style.display = currentStep > 1 ? 'inline-flex' : 'none';

            // Show/hide next/finish buttons
            if (currentStep < totalSteps) {
                nextBtn.style.display = 'inline-flex';
                finishBtn.style.display = 'none';
            } else {
                nextBtn.style.display = 'none';
                finishBtn.style.display = 'inline-flex';
            }
        }

        function loadStepContent(step) {
            switch (step) {
                case 2:
                    loadCurrentImages();
                    setupImageUpload();
                    break;
                case 4:
                    updateReviewContent();
                    break;
            }
        }

        function loadCurrentImages() {
            const roomId = getCurrentRoomId();
            const currentImagesGrid = document.getElementById('currentImagesGrid');

            currentImagesGrid.innerHTML = `
                <div class="loading-images">
                    <i class="fas fa-spinner fa-spin"></i>
                    <span>Loading current images...</span>
                </div>
            `;

            // Fetch current room images
            fetch(`ajax/get-room-images.php?room_id=${roomId}`)
                .then(response => response.json())
                .then(data => {
                    if (data.success) {
                        displayCurrentImages(data.images);
                    } else {
                        currentImagesGrid.innerHTML = `
                            <div class="no-images">
                                <i class="fas fa-image"></i>
                                <span>No images found for this room</span>
                            </div>
                        `;
                    }
                })
                .catch(error => {
                    console.error('Error loading images:', error);
                    currentImagesGrid.innerHTML = `
                        <div class="error-loading">
                            <i class="fas fa-exclamation-triangle"></i>
                            <span>Error loading images</span>
                        </div>
                    `;
                });
        }

        function displayCurrentImages(images) {
            const currentImagesGrid = document.getElementById('currentImagesGrid');

            if (!images || images.length === 0) {
                currentImagesGrid.innerHTML = `
                    <div class="no-images">
                        <i class="fas fa-image"></i>
                        <span>No images uploaded yet</span>
                    </div>
                `;
                return;
            }

            currentImagesGrid.innerHTML = images.map(image => `
                <div class="current-image-item" data-image-id="${image.image_id}">
                    <img src="${image.image_url}" alt="${image.image_caption || 'Room image'}" loading="lazy">
                    <div class="image-actions">
                        <button type="button" class="image-action-btn btn-primary-image"
                                onclick="setPrimaryImage(${image.image_id})"
                                title="Set as primary image"
                                ${image.is_primary ? 'style="background: #10b981;"' : ''}>
                            <i class="fas fa-star"></i>
                        </button>
                        <button type="button" class="image-action-btn btn-delete-image"
                                onclick="deleteImage(${image.image_id})"
                                title="Delete image">
                            <i class="fas fa-trash"></i>
                        </button>
                    </div>
                </div>
            `).join('');
        }

        function setupImageUpload() {
            const uploadArea = document.getElementById('imageUploadArea');
            const fileInput = document.getElementById('roomImageInput');

            // Drag and drop functionality
            uploadArea.addEventListener('dragover', (e) => {
                e.preventDefault();
                uploadArea.querySelector('.upload-dropzone').classList.add('dragover');
            });

            uploadArea.addEventListener('dragleave', (e) => {
                e.preventDefault();
                uploadArea.querySelector('.upload-dropzone').classList.remove('dragover');
            });

            uploadArea.addEventListener('drop', (e) => {
                e.preventDefault();
                uploadArea.querySelector('.upload-dropzone').classList.remove('dragover');
                const files = e.dataTransfer.files;
                handleImageUpload(files);
            });

            // File input change
            fileInput.addEventListener('change', (e) => {
                handleImageUpload(e.target.files);
            });
        }

        function handleImageUpload(files) {
            if (!files || files.length === 0) return;

            const roomId = getCurrentRoomId();
            const uploadProgressSection = document.getElementById('uploadProgressSection');
            const uploadProgressList = document.getElementById('uploadProgressList');

            uploadProgressSection.style.display = 'block';
            uploadProgressList.innerHTML = '';

            Array.from(files).forEach((file, index) => {
                if (!file.type.startsWith('image/')) {
                    showNotification(`File "${file.name}" is not an image`, 'error');
                    return;
                }

                if (file.size > 5 * 1024 * 1024) { // 5MB limit
                    showNotification(`File "${file.name}" is too large (max 5MB)`, 'error');
                    return;
                }

                uploadSingleImage(file, roomId, index);
            });
        }

        function uploadSingleImage(file, roomId, index) {
            const formData = new FormData();
            formData.append('image', file);
            formData.append('room_id', roomId);
            formData.append('image_caption', `Room image ${index + 1}`);

            const progressItem = document.createElement('div');
            progressItem.className = 'upload-progress-item';
            progressItem.innerHTML = `
                <div class="progress-info">
                    <span class="file-name">${file.name}</span>
                    <span class="progress-status">Uploading...</span>
                </div>
                <div class="progress-bar">
                    <div class="progress-fill" style="width: 0%"></div>
                </div>
            `;
            document.getElementById('uploadProgressList').appendChild(progressItem);

            fetch('ajax/upload-room-image.php', {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    progressItem.querySelector('.progress-status').textContent = 'Completed';
                    progressItem.querySelector('.progress-fill').style.width = '100%';
                    progressItem.querySelector('.progress-fill').style.background = '#10b981';

                    // Reload current images
                    setTimeout(() => {
                        loadCurrentImages();
                    }, 500);
                } else {
                    progressItem.querySelector('.progress-status').textContent = 'Failed: ' + data.message;
                    progressItem.querySelector('.progress-fill').style.background = '#ef4444';
                }
            })
            .catch(error => {
                console.error('Upload error:', error);
                progressItem.querySelector('.progress-status').textContent = 'Upload failed';
                progressItem.querySelector('.progress-fill').style.background = '#ef4444';
            });
        }

        function getCurrentRoomId() {
            // Extract room ID from the current modal or form context
            const modal = document.getElementById('editRoomModal');
            if (modal && modal.dataset.roomId) {
                return modal.dataset.roomId;
            }

            // Fallback: extract from room number in the form
            const roomNumberInput = document.getElementById('edit_room_number');
            if (roomNumberInput && roomNumberInput.value) {
                // Try to find the room ID from the rooms data on the page
                const roomCards = document.querySelectorAll('.room-card');
                for (const card of roomCards) {
                    const cardRoomNumber = card.querySelector('.room-number')?.textContent;
                    if (cardRoomNumber === roomNumberInput.value) {
                        const editBtn = card.querySelector('[onclick*="editRoom"]');
                        if (editBtn) {
                            const match = editBtn.getAttribute('onclick').match(/editRoom\((\d+)\)/);
                            return match ? match[1] : null;
                        }
                    }
                }
            }

            // Last resort: try to extract from URL or other sources
            console.warn('Could not determine current room ID');
            return null;
        }

        function updateReviewContent() {
            // Update review content with current form values
            document.getElementById('review-room-number').textContent = document.getElementById('edit_room_number').value;
            document.getElementById('review-category').textContent = document.getElementById('edit_category_id').selectedOptions[0].text;
            document.getElementById('review-floor').textContent = document.getElementById('edit_floor_number').value;
            document.getElementById('review-size').textContent = document.getElementById('edit_room_size').value + ' m²';
            document.getElementById('review-occupancy').textContent = document.getElementById('edit_max_occupancy').value;
            document.getElementById('review-bed').textContent = document.getElementById('edit_bed_type').selectedOptions[0].text;
            document.getElementById('review-price').textContent = 'GHS ' + document.getElementById('edit_base_price').value;
            document.getElementById('review-status').textContent = document.getElementById('edit_maintenance_status').selectedOptions[0].text;

            // Update features review
            const features = [];
            document.querySelectorAll('.feature-checkbox:checked').forEach(checkbox => {
                const label = checkbox.nextElementSibling.querySelector('.feature-name').textContent;
                features.push(label);
            });

            document.getElementById('review-features').innerHTML = features.length > 0
                ? features.map(feature => `<span class="feature-badge">${feature}</span>`).join('')
                : '<span class="no-features">No additional features selected</span>';
        }

        function finishWizard() {
            const confirmCheckbox = document.getElementById('confirmChanges');
            if (!confirmCheckbox.checked) {
                showNotification('Please confirm that you have reviewed all changes', 'error');
                return;
            }

            // Get the room ID and save changes
            const roomId = getCurrentRoomId();
            if (!roomId) {
                showNotification('Unable to determine room ID. Please try again.', 'error');
                return;
            }

            console.log('Finishing wizard for room ID:', roomId);
            saveRoomChanges(roomId);
        }

        // Auto-test on page load (only in debug mode)
        if (window.location.search.includes('debug=1')) {
            document.addEventListener('DOMContentLoaded', function() {
                setTimeout(() => {
                    checkSessionStatus();
                    testRoomFunctions();
                }, 2000);
            });
        }

        function exportRooms() {
            alert('Export rooms data\n\nThis would generate and download a CSV/Excel file with all room information.');
        }

        // Auto-refresh room statistics
        function refreshRoomStats() {
            // This would fetch updated room statistics from the server
            console.log('Refreshing room statistics...');
        }

        // Refresh every 60 seconds
        setInterval(refreshRoomStats, 60000);

        // Initialize filter functionality on page load
        document.addEventListener('DOMContentLoaded', function() {
            // Set initial visible count
            const totalRooms = document.querySelectorAll('.room-card').length;
            const visibleCountElement = document.getElementById('visibleCount');
            if (visibleCountElement) {
                visibleCountElement.textContent = totalRooms;
            }

            // Debug: Check if modal exists
            const modalElement = document.getElementById('populateRoomsModal');
            if (modalElement) {
                console.log('Populate Rooms Modal found successfully');
            } else {
                console.error('Populate Rooms Modal NOT found');
            }

            // Debug: Check if Bootstrap is loaded
            if (typeof bootstrap !== 'undefined') {
                console.log('Bootstrap is loaded');
            } else {
                console.error('Bootstrap is NOT loaded');
            }
        });

        // Admin Header Functionality
        class AdminHeaderManager {
            constructor() {
                this.notificationBtn = document.getElementById('notificationsBtn');
                this.messageBtn = document.getElementById('messagesBtn');
                this.settingsBtn = document.getElementById('quickSettingsBtn');
                this.lastUpdate = 0;
                this.updateInterval = 30000; // 30 seconds

                this.init();
            }

            init() {
                this.setupEventListeners();
                this.loadInitialData();
                this.startPeriodicUpdates();
            }

            setupEventListeners() {
                // Notifications
                if (this.notificationBtn) {
                    this.notificationBtn.addEventListener('click', () => {
                        this.loadNotifications();
                    });
                }

                // Messages
                if (this.messageBtn) {
                    this.messageBtn.addEventListener('click', () => {
                        this.loadMessages();
                    });
                }

                // Settings
                if (this.settingsBtn) {
                    this.settingsBtn.addEventListener('click', () => {
                        this.loadSettings();
                    });
                }

                // Mark all as read buttons
                document.addEventListener('click', (e) => {
                    if (e.target.id === 'markAllNotificationsRead') {
                        this.markAllNotificationsRead();
                    }
                    if (e.target.id === 'markAllMessagesRead') {
                        this.markAllMessagesRead();
                    }
                });

                // Setting toggles
                document.addEventListener('change', (e) => {
                    if (e.target.matches('.setting-control input[type="checkbox"]')) {
                        this.toggleSetting(e.target);
                    }
                });
            }

            async loadNotifications() {
                const dropdown = document.getElementById('notificationsList');
                if (!dropdown) return;

                try {
                    console.log('Fetching notifications from:', 'api/notifications.php?action=get_notifications');
                    const response = await fetch('api/notifications.php?action=get_notifications');
                    console.log('Response status:', response.status);

                    if (!response.ok) {
                        throw new Error(`HTTP ${response.status}: ${response.statusText}`);
                    }

                    const data = await response.json();
                    console.log('Notifications data:', data);

                    if (data.success) {
                        this.renderNotifications(data.notifications);
                        this.updateNotificationCount(data.count);
                    } else {
                        throw new Error(data.error || 'Unknown error');
                    }
                } catch (error) {
                    console.error('Error loading notifications:', error);
                    dropdown.innerHTML = `<div class="empty-state">
                        <i class="fas fa-exclamation-triangle"></i>
                        <p>Error loading notifications</p>
                        <small>Check console for details</small>
                        <button onclick="adminHeader.loadNotifications()" class="btn btn-sm btn-primary mt-2">Retry</button>
                    </div>`;
                }
            }

            async loadMessages() {
                const dropdown = document.getElementById('messagesList');
                if (!dropdown) return;

                try {
                    console.log('Fetching messages from:', 'api/notifications.php?action=get_messages');
                    const response = await fetch('api/notifications.php?action=get_messages');
                    console.log('Messages response status:', response.status);

                    if (!response.ok) {
                        throw new Error(`HTTP ${response.status}: ${response.statusText}`);
                    }

                    const data = await response.json();
                    console.log('Messages data:', data);

                    if (data.success) {
                        this.renderMessages(data.messages);
                        this.updateMessageCount(data.count);
                    } else {
                        throw new Error(data.error || 'Unknown error');
                    }
                } catch (error) {
                    console.error('Error loading messages:', error);
                    dropdown.innerHTML = `<div class="empty-state">
                        <i class="fas fa-exclamation-triangle"></i>
                        <p>Error loading messages</p>
                        <small>Check console for details</small>
                        <button onclick="adminHeader.loadMessages()" class="btn btn-sm btn-primary mt-2">Retry</button>
                    </div>`;
                }
            }

            async loadSettings() {
                try {
                    const response = await fetch('api/notifications.php?action=get_settings');
                    const data = await response.json();

                    if (data.success) {
                        this.updateSettingsUI(data.settings);
                    }
                } catch (error) {
                    console.error('Error loading settings:', error);
                }
            }

            renderNotifications(notifications) {
                const container = document.getElementById('notificationsList');
                if (!container) return;

                if (notifications.length === 0) {
                    container.innerHTML = `
                        <div class="empty-state">
                            <i class="fas fa-bell"></i>
                            <p>No notifications</p>
                            <small class="text-muted">You'll see notifications here when there are new bookings, reviews, or system updates.</small>
                        </div>`;
                    return;
                }

                const html = notifications.map(notification => `
                    <div class="notification-item ${notification.is_read ? '' : 'unread'}" data-type="${notification.type}" data-id="${notification.reference_id}">
                        <div class="notification-content">
                            <div class="notification-icon ${notification.type}">
                                <i class="fas fa-${this.getNotificationIcon(notification.type)}"></i>
                            </div>
                            <div class="notification-text">
                                <div class="notification-title">${notification.title}</div>
                                <div class="notification-message">${notification.message}</div>
                                <div class="notification-time">${this.timeAgo(notification.created_at)}</div>
                            </div>
                        </div>
                    </div>
                `).join('');

                container.innerHTML = html;

                // Add click handlers
                container.querySelectorAll('.notification-item').forEach(item => {
                    item.addEventListener('click', () => {
                        this.markNotificationAsRead(item.dataset.type, item.dataset.id);
                        item.classList.remove('unread');
                    });
                });
            }

            renderMessages(messages) {
                const container = document.getElementById('messagesList');
                if (!container) return;

                if (messages.length === 0) {
                    container.innerHTML = `
                        <div class="empty-state">
                            <i class="fas fa-envelope"></i>
                            <p>No messages</p>
                            <small class="text-muted">Guest inquiries and communications will appear here.</small>
                        </div>`;
                    return;
                }

                const html = messages.map(message => `
                    <div class="message-item ${message.is_read ? '' : 'unread'}" data-type="${message.type}" data-id="${message.reference_id}">
                        <div class="message-content">
                            <div class="message-icon ${message.type}">
                                <i class="fas fa-${this.getMessageIcon(message.type)}"></i>
                            </div>
                            <div class="message-text">
                                <div class="message-title">${message.sender_name}</div>
                                <div class="message-preview">${message.subject}</div>
                                <div class="message-time">${this.timeAgo(message.created_at)}</div>
                            </div>
                        </div>
                    </div>
                `).join('');

                container.innerHTML = html;
            }

            updateSettingsUI(settings) {
                Object.keys(settings).forEach(key => {
                    const checkbox = document.getElementById(this.camelCase(key));
                    if (checkbox) {
                        checkbox.checked = settings[key];
                    }
                });
            }

            async toggleSetting(checkbox) {
                const setting = this.snakeCase(checkbox.id);
                const value = checkbox.checked;

                try {
                    const response = await fetch('api/notifications.php?action=toggle_setting', {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                        },
                        body: JSON.stringify({ setting, value })
                    });

                    const data = await response.json();
                    if (!data.success) {
                        checkbox.checked = !value; // Revert on error
                        console.error('Error updating setting:', data.error);
                    }
                } catch (error) {
                    checkbox.checked = !value; // Revert on error
                    console.error('Error updating setting:', error);
                }
            }

            async markNotificationAsRead(type, id) {
                try {
                    await fetch('api/notifications.php?action=mark_notification_read', {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                        },
                        body: JSON.stringify({ type, id })
                    });
                } catch (error) {
                    console.error('Error marking notification as read:', error);
                }
            }

            async markAllNotificationsRead() {
                this.loadNotifications();
            }

            async markAllMessagesRead() {
                this.loadMessages();
            }

            updateNotificationCount(count) {
                const badge = document.getElementById('notificationCount');
                if (badge) {
                    badge.textContent = count || 0;
                    badge.style.display = 'inline';

                    // Add visual styling based on count
                    if (count > 0) {
                        badge.classList.add('has-notifications');
                        badge.classList.remove('no-notifications');
                    } else {
                        badge.classList.add('no-notifications');
                        badge.classList.remove('has-notifications');
                    }
                }
            }

            updateMessageCount(count) {
                const badge = document.getElementById('messageCount');
                if (badge) {
                    badge.textContent = count || 0;
                    badge.style.display = 'inline';

                    // Add visual styling based on count
                    if (count > 0) {
                        badge.classList.add('has-notifications');
                        badge.classList.remove('no-notifications');
                    } else {
                        badge.classList.add('no-notifications');
                        badge.classList.remove('has-notifications');
                    }
                }
            }

            loadInitialData() {
                this.loadSettings();
            }

            startPeriodicUpdates() {
                setInterval(() => {
                    this.updateCounts();
                }, this.updateInterval);
            }

            async updateCounts() {
                try {
                    const [notificationsResponse, messagesResponse] = await Promise.all([
                        fetch('api/notifications.php?action=get_notifications'),
                        fetch('api/notifications.php?action=get_messages')
                    ]);

                    const [notificationsData, messagesData] = await Promise.all([
                        notificationsResponse.json(),
                        messagesResponse.json()
                    ]);

                    if (notificationsData.success) {
                        this.updateNotificationCount(notificationsData.count);
                    }

                    if (messagesData.success) {
                        this.updateMessageCount(messagesData.count);
                    }
                } catch (error) {
                    console.error('Error updating counts:', error);
                }
            }

            getNotificationIcon(type) {
                const icons = {
                    booking: 'calendar-plus',
                    review: 'star',
                    payment: 'credit-card',
                    system: 'cog'
                };
                return icons[type] || 'bell';
            }

            getMessageIcon(type) {
                const icons = {
                    guest_inquiry: 'user',
                    review_response: 'star',
                    system: 'cog'
                };
                return icons[type] || 'envelope';
            }

            timeAgo(dateString) {
                const now = new Date();
                const date = new Date(dateString);
                const diffInSeconds = Math.floor((now - date) / 1000);

                if (diffInSeconds < 60) return 'just now';
                if (diffInSeconds < 3600) return `${Math.floor(diffInSeconds / 60)} minutes ago`;
                if (diffInSeconds < 86400) return `${Math.floor(diffInSeconds / 3600)} hours ago`;
                return `${Math.floor(diffInSeconds / 86400)} days ago`;
            }

            camelCase(str) {
                return str.replace(/_([a-z])/g, (match, letter) => letter.toUpperCase());
            }

            snakeCase(str) {
                return str.replace(/([A-Z])/g, '_$1').toLowerCase();
            }
        }

        // Initialize Admin Header Manager
        const adminHeader = new AdminHeaderManager();
    </script>
</body>
</html>
