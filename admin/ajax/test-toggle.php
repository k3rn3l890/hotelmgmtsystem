<?php
session_start();
require_once '../../config/database.php';

// Set JSON header
header('Content-Type: application/json');

// Simulate admin session for testing
$_SESSION['user_id'] = 1;
$_SESSION['user_type'] = 'admin';

try {
    // Initialize database connection
    $database = new Database();
    $pdo = $database->getConnection();
    
    if (!$pdo) {
        throw new Exception("Failed to establish database connection");
    }
    
    // Get first room for testing
    $stmt = $pdo->prepare("SELECT room_id, room_number, maintenance_status FROM rooms LIMIT 1");
    $stmt->execute();
    $room = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$room) {
        echo json_encode([
            'success' => false,
            'message' => 'No rooms found in database'
        ]);
        exit;
    }
    
    $room_id = $room['room_id'];
    $current_status = $room['maintenance_status'];
    
    // Determine new status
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
    
    // Test the update
    $update_stmt = $pdo->prepare("UPDATE rooms SET maintenance_status = ? WHERE room_id = ?");
    $result = $update_stmt->execute([$new_status, $room_id]);
    $affected_rows = $update_stmt->rowCount();
    
    // Verify the change
    $verify_stmt = $pdo->prepare("SELECT maintenance_status FROM rooms WHERE room_id = ?");
    $verify_stmt->execute([$room_id]);
    $updated_room = $verify_stmt->fetch(PDO::FETCH_ASSOC);
    
    echo json_encode([
        'success' => true,
        'test_room' => $room,
        'old_status' => $current_status,
        'new_status' => $new_status,
        'update_result' => $result,
        'affected_rows' => $affected_rows,
        'verified_status' => $updated_room['maintenance_status'],
        'update_successful' => ($updated_room['maintenance_status'] === $new_status)
    ], JSON_PRETTY_PRINT);
    
} catch (PDOException $e) {
    echo json_encode([
        'success' => false,
        'error' => 'Database error: ' . $e->getMessage(),
        'code' => $e->getCode(),
        'file' => $e->getFile(),
        'line' => $e->getLine()
    ], JSON_PRETTY_PRINT);
} catch (Exception $e) {
    echo json_encode([
        'success' => false,
        'error' => 'Error: ' . $e->getMessage(),
        'file' => $e->getFile(),
        'line' => $e->getLine()
    ], JSON_PRETTY_PRINT);
}
?>
