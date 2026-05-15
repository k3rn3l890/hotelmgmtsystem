<?php
session_start();
require_once '../../config/database.php';

// Set JSON header
header('Content-Type: application/json');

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

// Check if user is logged in and is admin
if (!isset($_SESSION['user_id'])) {
    echo json_encode(['success' => false, 'message' => 'User not logged in']);
    exit;
}

$user_type = $_SESSION['user_type'] ?? $_SESSION['role'] ?? $_SESSION['user_role'] ?? 'guest';
if ($user_type !== 'admin') {
    echo json_encode(['success' => false, 'message' => 'Admin access required. Current user type: ' . $user_type]);
    exit;
}

try {
    // Initialize database connection
    $database = new Database();
    $pdo = $database->getConnection();

    if (!$pdo) {
        throw new Exception("Failed to establish database connection");
    }

    error_log("Database connection established successfully");

    // First, check if rooms table exists
    $table_check = $pdo->query("SHOW TABLES LIKE 'rooms'");
    if ($table_check->rowCount() === 0) {
        throw new Exception("Rooms table does not exist in database");
    }

    error_log("Rooms table exists, checking for room ID: $room_id");

    // Get current room status
    $stmt = $pdo->prepare("SELECT room_id, maintenance_status FROM rooms WHERE room_id = ?");
    $stmt->execute([$room_id]);
    $room = $stmt->fetch(PDO::FETCH_ASSOC);

    // Log the room lookup for debugging
    error_log("Toggle maintenance - Room lookup: room_id=$room_id, found=" . ($room ? 'yes' : 'no'));
    if ($room) {
        error_log("Current room status: " . $room['maintenance_status']);
    }

    if (!$room) {
        echo json_encode(['success' => false, 'message' => 'Room not found', 'room_id' => $room_id]);
        exit;
    }
    
    // Determine new status
    $current_status = $room['maintenance_status'];
    $new_status = '';
    
    switch ($current_status) {
        case 'available':
            $new_status = 'maintenance';
            break;
        case 'maintenance':
            $new_status = 'out_of_order';
            break;
        case 'out_of_order':
            $new_status = 'available';
            break;
        default:
            $new_status = 'available';
    }
    
    // Simple update without checking for updated_at column
    error_log("Attempting to update room $room_id from '$current_status' to '$new_status'");

    $stmt = $pdo->prepare("UPDATE rooms SET maintenance_status = ? WHERE room_id = ?");
    $result = $stmt->execute([$new_status, $room_id]);

    // Check how many rows were affected
    $affected_rows = $stmt->rowCount();
    error_log("Toggle maintenance - UPDATE result: " . ($result ? 'success' : 'failed') . ", affected rows: $affected_rows");
    
    if ($result && $affected_rows > 0) {
        error_log("Room status successfully updated from '$current_status' to '$new_status'");

        echo json_encode([
            'success' => true,
            'message' => 'Room status updated successfully',
            'old_status' => $current_status,
            'new_status' => $new_status,
            'room_id' => $room_id,
            'affected_rows' => $affected_rows
        ]);
    } else {
        error_log("Failed to update room status - result: " . ($result ? 'true' : 'false') . ", affected_rows: $affected_rows");
        echo json_encode([
            'success' => false,
            'message' => 'Failed to update room status',
            'debug' => "Query executed but no rows affected. Room ID: $room_id, Current status: $current_status, New status: $new_status"
        ]);
    }
    
} catch (PDOException $e) {
    $error_details = [
        'message' => $e->getMessage(),
        'code' => $e->getCode(),
        'file' => $e->getFile(),
        'line' => $e->getLine(),
        'room_id' => $room_id ?? 'unknown',
        'current_status' => $current_status ?? 'unknown',
        'new_status' => $new_status ?? 'unknown'
    ];
    error_log("Database error in toggle-maintenance.php: " . json_encode($error_details));
    echo json_encode([
        'success' => false,
        'message' => 'Database error occurred',
        'debug' => $e->getMessage() // Include actual error for debugging
    ]);
} catch (Exception $e) {
    $error_details = [
        'message' => $e->getMessage(),
        'code' => $e->getCode(),
        'file' => $e->getFile(),
        'line' => $e->getLine(),
        'room_id' => $room_id ?? 'unknown'
    ];
    error_log("Error in toggle-maintenance.php: " . json_encode($error_details));
    echo json_encode([
        'success' => false,
        'message' => 'An error occurred',
        'debug' => $e->getMessage() // Include actual error for debugging
    ]);
}
?>
