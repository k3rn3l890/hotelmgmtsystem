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

// Get room ID
$room_id = $_GET['room_id'] ?? null;

if (!$room_id) {
    echo json_encode(['success' => false, 'message' => 'Room ID is required']);
    exit;
}

try {
    // Initialize database connection
    $database = new Database();
    $pdo = $database->getConnection();
    
    // Get room images
    $stmt = $pdo->prepare("
        SELECT 
            image_id,
            image_url,
            image_caption,
            is_primary,
            upload_date,
            file_size,
            image_order
        FROM room_images 
        WHERE room_id = ? 
        ORDER BY is_primary DESC, image_order ASC, upload_date ASC
    ");
    $stmt->execute([$room_id]);
    $images = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Format image URLs to be absolute paths
    foreach ($images as &$image) {
        // Ensure the image URL is properly formatted
        if (!empty($image['image_url'])) {
            // If it's a relative path, make it absolute
            if (strpos($image['image_url'], 'http') !== 0) {
                $image['image_url'] = '../../' . ltrim($image['image_url'], '/');
            }
        }
        
        // Format file size
        if ($image['file_size']) {
            $image['file_size_formatted'] = formatFileSize($image['file_size']);
        }
        
        // Format upload date
        if ($image['upload_date']) {
            $image['upload_date_formatted'] = date('M j, Y', strtotime($image['upload_date']));
        }
    }
    
    echo json_encode([
        'success' => true,
        'images' => $images,
        'total_images' => count($images),
        'has_primary' => !empty(array_filter($images, function($img) { return $img['is_primary']; }))
    ]);

} catch (Exception $e) {
    error_log("Error fetching room images: " . $e->getMessage());
    echo json_encode([
        'success' => false, 
        'message' => 'Error fetching room images: ' . $e->getMessage()
    ]);
}

function formatFileSize($bytes) {
    if ($bytes >= 1048576) {
        return number_format($bytes / 1048576, 2) . ' MB';
    } elseif ($bytes >= 1024) {
        return number_format($bytes / 1024, 2) . ' KB';
    } else {
        return $bytes . ' bytes';
    }
}
?>
