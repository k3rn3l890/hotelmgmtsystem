<?php
session_start();
require_once '../../config/database.php';

// Set JSON header
header('Content-Type: application/json');

// Check if user is logged in and is admin
if (!isset($_SESSION['user_id'])) {
    echo json_encode(['success' => false, 'message' => 'User not logged in']);
    exit;
}

// Check if user type is admin (checking the correct session variable)
$user_type = $_SESSION['user_type'] ?? $_SESSION['role'] ?? $_SESSION['user_role'] ?? 'guest';
if ($user_type !== 'admin') {
    echo json_encode(['success' => false, 'message' => 'Admin access required. Current user type: ' . $user_type]);
    exit;
}

// Check if request method is POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'message' => 'Invalid request method']);
    exit;
}

// Get JSON input
$input = json_decode(file_get_contents('php://input'), true);

if (!isset($input['room_id']) || !is_numeric($input['room_id'])) {
    echo json_encode(['success' => false, 'message' => 'Invalid room ID']);
    exit;
}

$room_id = (int)$input['room_id'];

try {
    // Initialize database connection
    $database = new Database();
    $pdo = $database->getConnection();

    // Start transaction
    $pdo->beginTransaction();
    
    // Get room details before deletion for logging
    $stmt = $pdo->prepare("SELECT room_number, category_name FROM rooms r 
                          LEFT JOIN room_categories rc ON r.category_id = rc.category_id 
                          WHERE r.room_id = ?");
    $stmt->execute([$room_id]);
    $room = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$room) {
        $pdo->rollBack();
        echo json_encode(['success' => false, 'message' => 'Room not found']);
        exit;
    }
    
    // Check for active bookings
    $booking_check = $pdo->prepare("SELECT COUNT(*) as active_bookings FROM bookings 
                                   WHERE room_id = ? AND status IN ('confirmed', 'checked_in')");
    $booking_check->execute([$room_id]);
    $booking_result = $booking_check->fetch(PDO::FETCH_ASSOC);
    
    if ($booking_result['active_bookings'] > 0) {
        $pdo->rollBack();
        echo json_encode(['success' => false, 'message' => 'Cannot delete room with active bookings']);
        exit;
    }
    
    // Delete related records first (to maintain referential integrity)
    
    // Delete room images
    $pdo->prepare("DELETE FROM room_images WHERE room_id = ?")->execute([$room_id]);
    
    // Delete room amenities
    $pdo->prepare("DELETE FROM room_amenities WHERE room_id = ?")->execute([$room_id]);
    
    // Update any historical bookings to set room_id to NULL (preserve booking history)
    $pdo->prepare("UPDATE bookings SET room_id = NULL WHERE room_id = ?")->execute([$room_id]);
    
    // Delete the room
    $stmt = $pdo->prepare("DELETE FROM rooms WHERE room_id = ?");
    $result = $stmt->execute([$room_id]);
    
    if ($result && $stmt->rowCount() > 0) {
        // Log the action (create table if it doesn't exist)
        try {
            $pdo->exec("CREATE TABLE IF NOT EXISTS admin_logs (
                log_id INT AUTO_INCREMENT PRIMARY KEY,
                admin_id INT NOT NULL,
                action VARCHAR(100) NOT NULL,
                details TEXT,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                INDEX idx_admin_id (admin_id),
                INDEX idx_created_at (created_at)
            )");

            $log_stmt = $pdo->prepare("INSERT INTO admin_logs (admin_id, action, details, created_at) VALUES (?, ?, ?, NOW())");
            $log_stmt->execute([
                $_SESSION['user_id'],
                'room_deleted',
                "Deleted room: {$room['room_number']} ({$room['category_name']})"
            ]);
        } catch (Exception $log_error) {
            // Log error but don't fail the main operation
            error_log("Logging error: " . $log_error->getMessage());
        }
        
        // Commit transaction
        $pdo->commit();
        
        echo json_encode([
            'success' => true, 
            'message' => 'Room deleted successfully',
            'room_number' => $room['room_number']
        ]);
    } else {
        $pdo->rollBack();
        echo json_encode(['success' => false, 'message' => 'Failed to delete room']);
    }
    
} catch (PDOException $e) {
    $pdo->rollBack();
    error_log("Database error in delete-room.php: " . $e->getMessage());
    echo json_encode(['success' => false, 'message' => 'Database error occurred']);
} catch (Exception $e) {
    $pdo->rollBack();
    error_log("Error in delete-room.php: " . $e->getMessage());
    echo json_encode(['success' => false, 'message' => 'An error occurred']);
}
?>
