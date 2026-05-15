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

// Check if user type is admin
$user_type = $_SESSION['user_type'] ?? $_SESSION['role'] ?? $_SESSION['user_role'] ?? 'guest';
if ($user_type !== 'admin') {
    echo json_encode(['success' => false, 'message' => 'Admin access required']);
    exit;
}

// Check if this is a POST request
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'message' => 'Invalid request method']);
    exit;
}

// Get form data
$room_id = $_POST['room_id'] ?? null;
$image_caption = $_POST['image_caption'] ?? '';

if (!$room_id) {
    echo json_encode(['success' => false, 'message' => 'Room ID is required']);
    exit;
}

// Check if file was uploaded
if (!isset($_FILES['image']) || $_FILES['image']['error'] !== UPLOAD_ERR_OK) {
    $error_message = 'No file uploaded';
    if (isset($_FILES['image']['error'])) {
        switch ($_FILES['image']['error']) {
            case UPLOAD_ERR_INI_SIZE:
            case UPLOAD_ERR_FORM_SIZE:
                $error_message = 'File is too large';
                break;
            case UPLOAD_ERR_PARTIAL:
                $error_message = 'File upload was interrupted';
                break;
            case UPLOAD_ERR_NO_TMP_DIR:
                $error_message = 'Temporary directory missing';
                break;
            case UPLOAD_ERR_CANT_WRITE:
                $error_message = 'Failed to write file to disk';
                break;
        }
    }
    echo json_encode(['success' => false, 'message' => $error_message]);
    exit;
}

$uploaded_file = $_FILES['image'];

// Validate file type
$allowed_types = ['image/jpeg', 'image/jpg', 'image/png', 'image/webp'];
$file_type = mime_content_type($uploaded_file['tmp_name']);

if (!in_array($file_type, $allowed_types)) {
    echo json_encode(['success' => false, 'message' => 'Invalid file type. Only JPG, PNG, and WebP images are allowed']);
    exit;
}

// Validate file size (5MB max)
$max_size = 5 * 1024 * 1024; // 5MB
if ($uploaded_file['size'] > $max_size) {
    echo json_encode(['success' => false, 'message' => 'File is too large. Maximum size is 5MB']);
    exit;
}

try {
    // Initialize database connection
    $database = new Database();
    $pdo = $database->getConnection();
    
    // Verify room exists
    $stmt = $pdo->prepare("SELECT room_id FROM rooms WHERE room_id = ?");
    $stmt->execute([$room_id]);
    if (!$stmt->fetch()) {
        echo json_encode(['success' => false, 'message' => 'Room not found']);
        exit;
    }
    
    // Create upload directory if it doesn't exist
    $upload_dir = '../../uploads/rooms/' . $room_id . '/';
    if (!file_exists($upload_dir)) {
        if (!mkdir($upload_dir, 0755, true)) {
            echo json_encode(['success' => false, 'message' => 'Failed to create upload directory']);
            exit;
        }
    }
    
    // Generate unique filename
    $file_extension = pathinfo($uploaded_file['name'], PATHINFO_EXTENSION);
    $filename = 'room_' . $room_id . '_' . time() . '_' . uniqid() . '.' . $file_extension;
    $file_path = $upload_dir . $filename;
    
    // Move uploaded file
    if (!move_uploaded_file($uploaded_file['tmp_name'], $file_path)) {
        echo json_encode(['success' => false, 'message' => 'Failed to save uploaded file']);
        exit;
    }
    
    // Get image dimensions
    $image_info = getimagesize($file_path);
    $width = $image_info[0] ?? 0;
    $height = $image_info[1] ?? 0;
    
    // Check if this is the first image for this room (make it primary)
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM room_images WHERE room_id = ?");
    $stmt->execute([$room_id]);
    $existing_count = $stmt->fetchColumn();
    $is_primary = ($existing_count == 0) ? 1 : 0;
    
    // Get next image order
    $stmt = $pdo->prepare("SELECT COALESCE(MAX(image_order), 0) + 1 FROM room_images WHERE room_id = ?");
    $stmt->execute([$room_id]);
    $image_order = $stmt->fetchColumn();
    
    // Save image info to database
    $relative_path = 'uploads/rooms/' . $room_id . '/' . $filename;
    $stmt = $pdo->prepare("
        INSERT INTO room_images (
            room_id, 
            image_url, 
            image_caption, 
            is_primary, 
            image_order,
            file_size,
            width,
            height,
            upload_date
        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW())
    ");
    
    $stmt->execute([
        $room_id,
        $relative_path,
        $image_caption,
        $is_primary,
        $image_order,
        $uploaded_file['size'],
        $width,
        $height
    ]);
    
    $image_id = $pdo->lastInsertId();
    
    // Create thumbnail (optional)
    createThumbnail($file_path, $upload_dir . 'thumb_' . $filename, 300, 200);
    
    echo json_encode([
        'success' => true,
        'message' => 'Image uploaded successfully',
        'image_id' => $image_id,
        'image_url' => $relative_path,
        'is_primary' => $is_primary,
        'file_size' => $uploaded_file['size'],
        'dimensions' => $width . 'x' . $height
    ]);

} catch (Exception $e) {
    // Clean up uploaded file if database operation failed
    if (isset($file_path) && file_exists($file_path)) {
        unlink($file_path);
    }
    
    error_log("Error uploading room image: " . $e->getMessage());
    echo json_encode([
        'success' => false, 
        'message' => 'Error uploading image: ' . $e->getMessage()
    ]);
}

function createThumbnail($source_path, $thumb_path, $max_width, $max_height) {
    try {
        $image_info = getimagesize($source_path);
        if (!$image_info) return false;
        
        $mime_type = $image_info['mime'];
        
        // Create image resource from source
        switch ($mime_type) {
            case 'image/jpeg':
                $source_image = imagecreatefromjpeg($source_path);
                break;
            case 'image/png':
                $source_image = imagecreatefrompng($source_path);
                break;
            case 'image/webp':
                $source_image = imagecreatefromwebp($source_path);
                break;
            default:
                return false;
        }
        
        if (!$source_image) return false;
        
        $source_width = imagesx($source_image);
        $source_height = imagesy($source_image);
        
        // Calculate thumbnail dimensions
        $ratio = min($max_width / $source_width, $max_height / $source_height);
        $thumb_width = round($source_width * $ratio);
        $thumb_height = round($source_height * $ratio);
        
        // Create thumbnail
        $thumb_image = imagecreatetruecolor($thumb_width, $thumb_height);
        
        // Preserve transparency for PNG
        if ($mime_type === 'image/png') {
            imagealphablending($thumb_image, false);
            imagesavealpha($thumb_image, true);
        }
        
        imagecopyresampled(
            $thumb_image, $source_image,
            0, 0, 0, 0,
            $thumb_width, $thumb_height,
            $source_width, $source_height
        );
        
        // Save thumbnail
        switch ($mime_type) {
            case 'image/jpeg':
                imagejpeg($thumb_image, $thumb_path, 85);
                break;
            case 'image/png':
                imagepng($thumb_image, $thumb_path, 8);
                break;
            case 'image/webp':
                imagewebp($thumb_image, $thumb_path, 85);
                break;
        }
        
        imagedestroy($source_image);
        imagedestroy($thumb_image);
        
        return true;
    } catch (Exception $e) {
        error_log("Error creating thumbnail: " . $e->getMessage());
        return false;
    }
}
?>
