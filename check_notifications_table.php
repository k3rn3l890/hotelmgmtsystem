<?php
require_once 'config/config.php';
require_once 'config/database.php';

// Check database connection
$db = new Database();
$conn = $db->getConnection();

if (!$conn) {
    die("Database connection failed");
}

// Check if notifications table exists
$sql = "SHOW TABLES LIKE 'notifications'";
$stmt = $conn->query($sql);

if ($stmt->rowCount() > 0) {
    echo "Notifications table exists.\n";
    
    // Show table structure
    $sql = "DESCRIBE notifications";
    $stmt = $conn->query($sql);
    
    echo "Table structure:\n";
    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        echo "- {$row['Field']} ({$row['Type']})\n";
    }
    
    // Show sample data
    $sql = "SELECT * FROM notifications ORDER BY created_at DESC LIMIT 5";
    $stmt = $conn->query($sql);
    $notifications = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    echo "\nSample notifications (up to 5):\n";
    foreach ($notifications as $notification) {
        echo "- [{$notification['created_at']}] {$notification['title']}: {$notification['message']}\n";
    }
} else {
    echo "Notifications table does not exist.\n";
    
    // Create notifications table if it doesn't exist
    $sql = "
        CREATE TABLE IF NOT EXISTS notifications (
            notification_id INT PRIMARY KEY AUTO_INCREMENT,
            user_id INT,
            type ENUM('booking', 'payment', 'review', 'maintenance', 'system', 'other') NOT NULL,
            title VARCHAR(100) NOT NULL,
            message TEXT NOT NULL,
            reference_id VARCHAR(50),
            is_read BOOLEAN DEFAULT FALSE,
            admin_notification BOOLEAN DEFAULT FALSE,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
    ";
    
    if ($conn->exec($sql) !== false) {
        echo "Notifications table created successfully.\n";
        
        // Insert sample notifications
        $sample_notifications = [
            ['type' => 'booking', 'title' => 'New Booking', 'message' => 'New booking received for Room 101', 'admin_notification' => true],
            ['type' => 'payment', 'title' => 'Payment Received', 'message' => 'Payment of GHS 1,200.00 received for Booking #123', 'admin_notification' => true],
            ['type' => 'review', 'title' => 'New Review', 'message' => 'New 5-star review from John D.', 'admin_notification' => true],
            ['type' => 'system', 'title' => 'System Update', 'message' => 'System maintenance scheduled for tonight at 2 AM', 'admin_notification' => true],
            ['type' => 'other', 'title' => 'Welcome', 'message' => 'Welcome to the Evita Hotel Admin Panel', 'admin_notification' => true]
        ];
        
        $stmt = $conn->prepare("
            INSERT INTO notifications (type, title, message, admin_notification, created_at)
            VALUES (:type, :title, :message, :admin_notification, NOW() - INTERVAL :hours HOUR)
        ");
        
        $hours_ago = 0;
        foreach ($sample_notifications as $notification) {
            $stmt->execute([
                ':type' => $notification['type'],
                ':title' => $notification['title'],
                ':message' => $notification['message'],
                ':admin_notification' => $notification['admin_notification'] ? 1 : 0,
                ':hours' => $hours_ago
            ]);
            $hours_ago += 2; // Space out the sample notifications by 2 hours
        }
        
        echo "Sample notifications added.\n";
    } else {
        echo "Failed to create notifications table.\n";
        print_r($conn->errorInfo());
    }
}

echo "\nDone.";
?>
