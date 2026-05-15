<?php
require_once __DIR__ . '/../config/config.php';
$pdo = getDbConnection();
echo "<h2>Orphaned Bookings Report</h2>";

// Find bookings with missing users
echo "<h3>Bookings with Missing Users</h3>";
$stmt = $pdo->query("SELECT * FROM bookings WHERE user_id NOT IN (SELECT user_id FROM users)");
$rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
if (count($rows) === 0) {
    echo "<p>None.</p>";
} else {
    foreach ($rows as $row) {
        echo "<div>Booking ID: {$row['booking_id']} | User ID: {$row['user_id']} | Room ID: {$row['room_id']}</div>";
    }
}

// Find bookings with missing rooms
echo "<h3>Bookings with Missing Rooms</h3>";
$stmt = $pdo->query("SELECT * FROM bookings WHERE room_id NOT IN (SELECT room_id FROM rooms)");
$rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
if (count($rows) === 0) {
    echo "<p>None.</p>";
} else {
    foreach ($rows as $row) {
        echo "<div>Booking ID: {$row['booking_id']} | User ID: {$row['user_id']} | Room ID: {$row['room_id']}</div>";
    }
}

// Find rooms with missing categories
echo "<h3>Rooms with Missing Categories (affects bookings)</h3>";
$stmt = $pdo->query("SELECT * FROM rooms WHERE category_id NOT IN (SELECT category_id FROM room_categories)");
$rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
if (count($rows) === 0) {
    echo "<p>None.</p>";
} else {
    foreach ($rows as $row) {
        echo "<div>Room ID: {$row['room_id']} | Category ID: {$row['category_id']}</div>";
    }
}

// Find bookings referencing rooms with missing categories
$stmt = $pdo->query("SELECT b.* FROM bookings b LEFT JOIN rooms r ON b.room_id = r.room_id WHERE r.category_id NOT IN (SELECT category_id FROM room_categories) OR r.category_id IS NULL");
$rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
if (count($rows) > 0) {
    echo "<h3>Bookings referencing rooms with missing categories</h3>";
    foreach ($rows as $row) {
        echo "<div>Booking ID: {$row['booking_id']} | Room ID: {$row['room_id']}</div>";
    }
}

echo "<hr><p>To fix: Restore missing users/rooms/categories, or delete orphaned bookings.</p>"; 