<?php
require_once 'config/config.php';

echo "=== Direct Bookings Test ===\n\n";

// Get database connection
$pdo = getDbConnection();

// Test the exact query from admin bookings page
$test_query = "
    SELECT 
        b.*, 
        u.first_name, 
        u.last_name, 
        u.email, 
        u.phone, 
        r.room_number, 
        rc.category_name, 
        rc.base_price, 
        DATEDIFF(b.check_out_date, b.check_in_date) as nights, 
        COALESCE(b.payment_status, 'unpaid') AS payment_status,
        CASE 
            WHEN b.booking_status = 'confirmed' THEN 'Confirmed'
            WHEN b.booking_status = 'pending' THEN 'Pending'
            WHEN b.booking_status = 'cancelled' THEN 'Cancelled'
            WHEN b.booking_status = 'checked_in' THEN 'Checked In'
            WHEN b.booking_status = 'checked_out' THEN 'Checked Out'
            WHEN b.booking_status = 'no_show' THEN 'No Show'
            ELSE 'Unknown'
        END as status_display
    FROM bookings b
    LEFT JOIN users u ON b.user_id = u.user_id
    LEFT JOIN rooms r ON b.room_id = r.room_id
    LEFT JOIN room_categories rc ON r.category_id = rc.category_id
    ORDER BY b.booking_date DESC, b.check_in_date ASC
";

try {
    echo "Executing query...\n";
    $stmt = $pdo->prepare($test_query);
    $stmt->execute();
    $results = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    echo "Query executed successfully!\n";
    echo "Number of results: " . count($results) . "\n\n";
    
    if (count($results) > 0) {
        echo "First 3 bookings:\n";
        for ($i = 0; $i < min(3, count($results)); $i++) {
            $booking = $results[$i];
            echo "- Booking ID: " . $booking['booking_id'] . 
                 " | User: " . ($booking['first_name'] ?? 'NULL') . " " . ($booking['last_name'] ?? 'NULL') .
                 " | Room: " . ($booking['room_number'] ?? 'NULL') .
                 " | Status: " . $booking['booking_status'] . "\n";
        }
    } else {
        echo "No results found!\n";
        
        // Let's check if there are any bookings at all
        $simple_query = "SELECT COUNT(*) as count FROM bookings";
        $stmt = $pdo->prepare($simple_query);
        $stmt->execute();
        $count = $stmt->fetch(PDO::FETCH_ASSOC);
        echo "Total bookings in database: " . $count['count'] . "\n";
        
        if ($count['count'] > 0) {
            echo "There are bookings but the complex query returns nothing.\n";
            echo "Let's check the first booking:\n";
            
            $first_booking = $pdo->query("SELECT * FROM bookings LIMIT 1")->fetch(PDO::FETCH_ASSOC);
            echo "First booking: " . json_encode($first_booking) . "\n";
            
            // Check if user exists
            if (isset($first_booking['user_id'])) {
                $user_query = "SELECT * FROM users WHERE user_id = " . $first_booking['user_id'];
                $user = $pdo->query($user_query)->fetch(PDO::FETCH_ASSOC);
                echo "User exists: " . ($user ? 'YES' : 'NO') . "\n";
                if ($user) {
                    echo "User data: " . json_encode($user) . "\n";
                }
            }
            
            // Check if room exists
            if (isset($first_booking['room_id'])) {
                $room_query = "SELECT * FROM rooms WHERE room_id = " . $first_booking['room_id'];
                $room = $pdo->query($room_query)->fetch(PDO::FETCH_ASSOC);
                echo "Room exists: " . ($room ? 'YES' : 'NO') . "\n";
                if ($room) {
                    echo "Room data: " . json_encode($room) . "\n";
                }
            }
        }
    }
    
} catch (Exception $e) {
    echo "Error: " . $e->getMessage() . "\n";
}

echo "\n=== Test Complete ===\n";
?> 