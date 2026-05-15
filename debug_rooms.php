<?php
require_once 'config/config.php';

echo "=== Debug Rooms ===\n\n";

// Get database connection
$pdo = getDbConnection();

try {
    // Check rooms table
    $stmt = $pdo->query("SELECT COUNT(*) as count FROM rooms");
    $total_rooms = $stmt->fetch(PDO::FETCH_ASSOC)['count'];
    echo "Total rooms in database: {$total_rooms}\n\n";
    
    // Check the specific rooms used in bookings
    $stmt = $pdo->query("SELECT DISTINCT room_id FROM bookings");
    $booking_rooms = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    echo "Rooms used in bookings:\n";
    foreach ($booking_rooms as $room_ref) {
        $room_id = $room_ref['room_id'];
        echo "Checking room ID: {$room_id}\n";
        
        $stmt = $pdo->prepare("SELECT * FROM rooms WHERE room_id = ?");
        $stmt->execute([$room_id]);
        $room = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($room) {
            echo "- Room exists: YES | Room number: {$room['room_number']} | Category ID: {$room['category_id']}\n";
            
            // Check category
            $stmt = $pdo->prepare("SELECT * FROM room_categories WHERE category_id = ?");
            $stmt->execute([$room['category_id']]);
            $category = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if ($category) {
                echo "  Category exists: YES | Category name: {$category['category_name']}\n";
            } else {
                echo "  Category exists: NO | Category ID: {$room['category_id']}\n";
            }
        } else {
            echo "- Room exists: NO\n";
        }
        echo "\n";
    }
    
} catch (Exception $e) {
    echo "Error: " . $e->getMessage() . "\n";
}

echo "=== Debug Complete ===\n";
?> 