<?php
require_once '../config/config.php';

// Ensure admin access
if (!isAdmin()) {
    http_response_code(403);
    echo json_encode(['error' => 'Access denied']);
    exit();
}

try {
    // Create notifications table
    $sql = "CREATE TABLE IF NOT EXISTS notifications (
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
    )";
    
    executeQuery($sql);
    
    // Insert some sample notifications for testing
    $sampleNotifications = [
        [
            'user_id' => 1,
            'type' => 'booking',
            'title' => 'New Booking Request',
            'message' => 'A new booking request has been received for Room 101',
            'reference_id' => 'BOOK123',
            'admin_notification' => true
        ],
        [
            'user_id' => 1,
            'type' => 'payment',
            'title' => 'Payment Received',
            'message' => 'Payment of GH₵500 has been received for booking #BOOK123',
            'reference_id' => 'PAY456',
            'admin_notification' => true
        ],
        [
            'user_id' => 1,
            'type' => 'review',
            'title' => 'New Review',
            'message' => 'A guest has left a 5-star review for their recent stay',
            'reference_id' => 'REV789',
            'admin_notification' => true
        ]
    ];
    
    foreach ($sampleNotifications as $notification) {
        $sql = "INSERT INTO notifications (user_id, type, title, message, reference_id, admin_notification) 
                VALUES (?, ?, ?, ?, ?, ?)";
        executeQuery($sql, [
            $notification['user_id'],
            $notification['type'],
            $notification['title'],
            $notification['message'],
            $notification['reference_id'],
            $notification['admin_notification']
        ]);
    }
    
    echo json_encode([
        'success' => true,
        'message' => 'Notifications table created and sample data inserted successfully'
    ]);
    
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'error' => $e->getMessage()
    ]);
} 