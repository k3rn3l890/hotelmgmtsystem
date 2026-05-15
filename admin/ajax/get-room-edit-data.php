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

// Get room ID from query parameter
if (!isset($_GET['id']) || !is_numeric($_GET['id'])) {
    echo json_encode(['success' => false, 'message' => 'Invalid room ID']);
    exit;
}

$room_id = (int)$_GET['id'];

try {
    // Initialize database connection
    $database = new Database();
    $pdo = $database->getConnection();

    // Get room details
    $stmt = $pdo->prepare("
        SELECT r.*, rc.category_name
        FROM rooms r
        LEFT JOIN room_categories rc ON r.category_id = rc.category_id
        WHERE r.room_id = ?
    ");
    $stmt->execute([$room_id]);
    $room = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$room) {
        echo json_encode(['success' => false, 'message' => 'Room not found']);
        exit;
    }
    
    // Get all categories for dropdown
    $categories_stmt = $pdo->prepare("SELECT category_id, category_name FROM room_categories ORDER BY category_name");
    $categories_stmt->execute();
    $categories = $categories_stmt->fetchAll(PDO::FETCH_ASSOC);
    
    echo json_encode([
        'success' => true,
        'room' => $room,
        'categories' => $categories
    ]);
    
} catch (PDOException $e) {
    error_log("Database error in get-room-edit-data.php: " . $e->getMessage());
    echo json_encode(['success' => false, 'message' => 'Database error occurred']);
} catch (Exception $e) {
    error_log("Error in get-room-edit-data.php: " . $e->getMessage());
    echo json_encode(['success' => false, 'message' => 'An error occurred']);
}
?>
