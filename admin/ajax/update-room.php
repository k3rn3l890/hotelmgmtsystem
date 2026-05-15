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
$room_number = trim($input['room_number'] ?? '');
$category_id = (int)($input['category_id'] ?? 0);
$floor_number = (int)($input['floor_number'] ?? 1);
$room_size = (float)($input['room_size'] ?? 0);
$max_occupancy = (int)($input['max_occupancy'] ?? 1);
$bed_type = trim($input['bed_type'] ?? 'Double');
$base_price = (float)($input['base_price'] ?? 0);
$maintenance_status = trim($input['maintenance_status'] ?? 'available');
$has_balcony = (int)($input['has_balcony'] ?? 0);
$has_sea_view = (int)($input['has_sea_view'] ?? 0);

// Validate required fields
if (empty($room_number) || $category_id <= 0) {
    echo json_encode(['success' => false, 'message' => 'Room number and category are required']);
    exit;
}

try {
    // Initialize database connection
    $database = new Database();
    $pdo = $database->getConnection();

    // Check if room exists
    $check_room = $pdo->prepare("SELECT room_number FROM rooms WHERE room_id = ?");
    $check_room->execute([$room_id]);
    $existing_room = $check_room->fetch(PDO::FETCH_ASSOC);
    
    if (!$existing_room) {
        echo json_encode(['success' => false, 'message' => 'Room not found']);
        exit;
    }
    
    // Check for duplicate room number (excluding current room)
    $check_duplicate = $pdo->prepare("SELECT room_id FROM rooms WHERE room_number = ? AND room_id != ?");
    $check_duplicate->execute([$room_number, $room_id]);
    if ($check_duplicate->fetch()) {
        echo json_encode(['success' => false, 'message' => 'Room number already exists']);
        exit;
    }
    
    // Validate category exists
    $check_category = $pdo->prepare("SELECT category_id FROM room_categories WHERE category_id = ?");
    $check_category->execute([$category_id]);
    if (!$check_category->fetch()) {
        echo json_encode(['success' => false, 'message' => 'Invalid category selected']);
        exit;
    }
    
    // Update room
    $update_stmt = $pdo->prepare("
        UPDATE rooms SET 
            room_number = ?, 
            category_id = ?, 
            floor_number = ?, 
            room_size = ?, 
            bed_type = ?, 
            max_occupancy = ?, 
            base_price = ?, 
            has_balcony = ?, 
            has_sea_view = ?, 
            maintenance_status = ?, 
            updated_at = NOW()
        WHERE room_id = ?
    ");
    
    $result = $update_stmt->execute([
        $room_number, 
        $category_id, 
        $floor_number, 
        $room_size,
        $bed_type, 
        $max_occupancy, 
        $base_price, 
        $has_balcony,
        $has_sea_view, 
        $maintenance_status, 
        $room_id
    ]);
    
    if ($result && $update_stmt->rowCount() > 0) {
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
                'room_updated',
                "Updated room: {$room_number} (ID: {$room_id})"
            ]);
        } catch (Exception $log_error) {
            // Log error but don't fail the main operation
            error_log("Logging error: " . $log_error->getMessage());
        }
        
        echo json_encode([
            'success' => true, 
            'message' => 'Room updated successfully',
            'room_number' => $room_number
        ]);
    } else {
        echo json_encode(['success' => false, 'message' => 'No changes were made or room not found']);
    }
    
} catch (PDOException $e) {
    error_log("Database error in update-room.php: " . $e->getMessage());
    echo json_encode(['success' => false, 'message' => 'Database error occurred']);
} catch (Exception $e) {
    error_log("Error in update-room.php: " . $e->getMessage());
    echo json_encode(['success' => false, 'message' => 'An error occurred']);
}
?>
