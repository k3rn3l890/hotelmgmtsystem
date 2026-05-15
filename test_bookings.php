<?php
require_once 'config/config.php';

echo "=== Bookings Database Test ===\n\n";

// Test 1: Check total bookings
try {
    $total = fetchOne("SELECT COUNT(*) as count FROM bookings");
    echo "Total bookings in database: " . $total['count'] . "\n\n";
} catch (Exception $e) {
    echo "Error getting total bookings: " . $e->getMessage() . "\n\n";
}

// Test 2: Check if bookings table exists and has structure
try {
    $result = fetchAll("DESCRIBE bookings");
    echo "Bookings table structure:\n";
    foreach ($result as $column) {
        echo "- " . $column['Field'] . " (" . $column['Type'] . ")\n";
    }
    echo "\n";
} catch (Exception $e) {
    echo "Error checking table structure: " . $e->getMessage() . "\n\n";
}

// Test 3: Get all bookings with basic info
try {
    $bookings = fetchAll("
        SELECT 
            b.booking_id,
            b.user_id,
            b.room_id,
            b.booking_status,
            b.booking_date,
            b.check_in_date,
            b.check_out_date,
            b.total_amount,
            u.first_name,
            u.last_name,
            u.email,
            r.room_number
        FROM bookings b
        LEFT JOIN users u ON b.user_id = u.user_id
        LEFT JOIN rooms r ON b.room_id = r.room_id
        ORDER BY b.booking_date DESC
        LIMIT 10
    ");
    
    echo "Recent bookings:\n";
    if (empty($bookings)) {
        echo "No bookings found!\n";
    } else {
        foreach ($bookings as $booking) {
            echo "- Booking ID: " . $booking['booking_id'] . 
                 " | Guest: " . $booking['first_name'] . " " . $booking['last_name'] . 
                 " | Room: " . $booking['room_number'] . 
                 " | Status: " . $booking['booking_status'] . 
                 " | Date: " . $booking['booking_date'] . "\n";
        }
    }
    echo "\n";
} catch (Exception $e) {
    echo "Error getting bookings: " . $e->getMessage() . "\n\n";
}

// Test 4: Check if there are any users
try {
    $users = fetchOne("SELECT COUNT(*) as count FROM users");
    echo "Total users in database: " . $users['count'] . "\n\n";
} catch (Exception $e) {
    echo "Error getting users count: " . $e->getMessage() . "\n\n";
}

// Test 5: Check if there are any rooms
try {
    $rooms = fetchOne("SELECT COUNT(*) as count FROM rooms");
    echo "Total rooms in database: " . $rooms['count'] . "\n\n";
} catch (Exception $e) {
    echo "Error getting rooms count: " . $e->getMessage() . "\n\n";
}

echo "=== Test Complete ===\n";
?> 