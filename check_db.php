<?php
// Simple database check
try {
    $host = 'localhost';
    $dbname = 'evita_hotel';
    $username = 'root';
    $password = '';
    
    $pdo = new PDO("mysql:host=$host;dbname=$dbname", $username, $password);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    
    echo "Database connection successful!\n\n";
    
    // Check bookings table
    $stmt = $pdo->query("SELECT COUNT(*) as count FROM bookings");
    $result = $stmt->fetch(PDO::FETCH_ASSOC);
    echo "Total bookings: " . $result['count'] . "\n";
    
    if ($result['count'] > 0) {
        $stmt = $pdo->query("SELECT * FROM bookings ORDER BY booking_date DESC LIMIT 5");
        $bookings = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        echo "\nRecent bookings:\n";
        foreach ($bookings as $booking) {
            echo "- Booking ID: " . $booking['booking_id'] . 
                 " | User ID: " . $booking['user_id'] . 
                 " | Room ID: " . $booking['room_id'] . 
                 " | Status: " . $booking['booking_status'] . 
                 " | Date: " . $booking['booking_date'] . "\n";
        }
    }
    
    // Check users table
    $stmt = $pdo->query("SELECT COUNT(*) as count FROM users");
    $result = $stmt->fetch(PDO::FETCH_ASSOC);
    echo "\nTotal users: " . $result['count'] . "\n";
    
    // Check rooms table
    $stmt = $pdo->query("SELECT COUNT(*) as count FROM rooms");
    $result = $stmt->fetch(PDO::FETCH_ASSOC);
    echo "Total rooms: " . $result['count'] . "\n";
    
} catch (PDOException $e) {
    echo "Database connection failed: " . $e->getMessage() . "\n";
}
?> 