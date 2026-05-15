<?php
require_once 'config/config.php';

echo "<h1>Database Check</h1>";

// Check room count
$room_count = fetchOne("SELECT COUNT(*) as count FROM rooms")['count'];
echo "<p>Total rooms in database: <strong>{$room_count}</strong></p>";

// Check category count
$category_count = fetchOne("SELECT COUNT(*) as count FROM room_categories")['count'];
echo "<p>Total room categories: <strong>{$category_count}</strong></p>";

// List all rooms
$rooms = fetchAll("SELECT r.*, rc.category_name FROM rooms r JOIN room_categories rc ON r.category_id = rc.category_id");
if ($rooms) {
    echo "<h2>Rooms:</h2>";
    echo "<ul>";
    foreach ($rooms as $room) {
        $status = $room['is_available'] ? 'Available' : 'Unavailable';
        $maint = $room['maintenance_status'];
        echo "<li>Room {$room['room_number']} ({$room['category_name']}) - {$status} (Maintenance: {$maint})</li>";
    }
    echo "</ul>";
} else {
    echo "<p>No rooms found in database.</p>";
}

echo "<hr>";
echo "<p><a href='index.php'>Back to Home</a></p>";
?>