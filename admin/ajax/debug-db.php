<?php
// Simple database debug script
header('Content-Type: text/plain');

echo "=== Database Debug Information ===\n\n";

try {
    // Test basic PHP database connection
    $host = 'localhost';
    $dbname = 'evita_hotel';
    $username = 'root';
    $password = '';
    
    echo "Attempting to connect to database...\n";
    echo "Host: $host\n";
    echo "Database: $dbname\n";
    echo "Username: $username\n\n";
    
    $pdo = new PDO("mysql:host=$host;dbname=$dbname", $username, $password);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    
    echo "✓ Database connection successful!\n\n";
    
    // Check if rooms table exists
    $tables = $pdo->query("SHOW TABLES LIKE 'rooms'")->fetchAll();
    if (empty($tables)) {
        echo "✗ Rooms table does not exist!\n";
        echo "Available tables:\n";
        $all_tables = $pdo->query("SHOW TABLES")->fetchAll();
        foreach ($all_tables as $table) {
            echo "  - " . array_values($table)[0] . "\n";
        }
    } else {
        echo "✓ Rooms table exists!\n\n";
        
        // Show table structure
        echo "Rooms table structure:\n";
        $columns = $pdo->query("DESCRIBE rooms")->fetchAll();
        foreach ($columns as $column) {
            echo "  - {$column['Field']} ({$column['Type']}) {$column['Null']} {$column['Key']}\n";
        }
        echo "\n";
        
        // Count rooms
        $count = $pdo->query("SELECT COUNT(*) as total FROM rooms")->fetch();
        echo "Total rooms: {$count['total']}\n\n";
        
        if ($count['total'] > 0) {
            // Show sample rooms
            echo "Sample rooms:\n";
            $rooms = $pdo->query("SELECT room_id, room_number, maintenance_status FROM rooms LIMIT 5")->fetchAll();
            foreach ($rooms as $room) {
                echo "  - Room {$room['room_number']} (ID: {$room['room_id']}) - Status: {$room['maintenance_status']}\n";
            }
        }
    }
    
} catch (PDOException $e) {
    echo "✗ Database connection failed!\n";
    echo "Error: " . $e->getMessage() . "\n";
    echo "Code: " . $e->getCode() . "\n";
} catch (Exception $e) {
    echo "✗ General error!\n";
    echo "Error: " . $e->getMessage() . "\n";
}

echo "\n=== PHP Configuration ===\n";
echo "PHP Version: " . phpversion() . "\n";
echo "PDO Available: " . (extension_loaded('pdo') ? 'Yes' : 'No') . "\n";
echo "PDO MySQL Available: " . (extension_loaded('pdo_mysql') ? 'Yes' : 'No') . "\n";
?>
