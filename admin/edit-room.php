<?php
session_start();
require_once '../config/database.php';
require_once '../config/config.php';

// Check if user is logged in and is admin
if (!isset($_SESSION['user_id']) || $_SESSION['user_type'] !== 'admin') {
    header('Location: ../auth/login.php');
    exit;
}

// Get room ID from query parameter
if (!isset($_GET['id']) || !is_numeric($_GET['id'])) {
    header('Location: rooms.php?error=invalid_room_id');
    exit;
}

$room_id = (int)$_GET['id'];

try {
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
        header('Location: rooms.php?error=room_not_found');
        exit;
    }
    
    // Get all categories for dropdown
    $categories_stmt = $pdo->prepare("SELECT * FROM room_categories ORDER BY category_name");
    $categories_stmt->execute();
    $categories = $categories_stmt->fetchAll(PDO::FETCH_ASSOC);
    
} catch (PDOException $e) {
    error_log("Database error in edit-room.php: " . $e->getMessage());
    header('Location: rooms.php?error=database_error');
    exit;
}

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $room_number = trim($_POST['room_number']);
        $category_id = (int)$_POST['category_id'];
        $floor_number = (int)$_POST['floor_number'];
        $room_size = (float)$_POST['room_size'];
        $bed_type = trim($_POST['bed_type']);
        $max_occupancy = (int)$_POST['max_occupancy'];
        $base_price = (float)$_POST['base_price'];
        $has_balcony = isset($_POST['has_balcony']) ? 1 : 0;
        $has_sea_view = isset($_POST['has_sea_view']) ? 1 : 0;
        $maintenance_status = $_POST['maintenance_status'];
        
        // Validate required fields
        if (empty($room_number) || $category_id <= 0) {
            throw new Exception('Room number and category are required');
        }
        
        // Check for duplicate room number (excluding current room)
        $check_stmt = $pdo->prepare("SELECT room_id FROM rooms WHERE room_number = ? AND room_id != ?");
        $check_stmt->execute([$room_number, $room_id]);
        if ($check_stmt->fetch()) {
            throw new Exception('Room number already exists');
        }
        
        // Update room
        $update_stmt = $pdo->prepare("
            UPDATE rooms SET 
                room_number = ?, category_id = ?, floor_number = ?, room_size = ?, 
                bed_type = ?, max_occupancy = ?, base_price = ?, has_balcony = ?, 
                has_sea_view = ?, maintenance_status = ?, updated_at = NOW()
            WHERE room_id = ?
        ");
        
        $result = $update_stmt->execute([
            $room_number, $category_id, $floor_number, $room_size,
            $bed_type, $max_occupancy, $base_price, $has_balcony,
            $has_sea_view, $maintenance_status, $room_id
        ]);
        
        if ($result) {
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
                    "Updated room: {$room_number}"
                ]);
            } catch (Exception $log_error) {
                // Log error but don't fail the main operation
                error_log("Logging error: " . $log_error->getMessage());
            }
            
            header('Location: rooms.php?success=room_updated');
            exit;
        } else {
            throw new Exception('Failed to update room');
        }
        
    } catch (Exception $e) {
        $error_message = $e->getMessage();
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Edit Room - Hotel Admin</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        :root {
            --luxury-gold: #D4AF37;
            --luxury-black: #1a1a1a;
            --luxury-white: #ffffff;
            --luxury-charcoal: #2d2d2d;
        }
        
        body {
            background: linear-gradient(135deg, #f8fafc 0%, #e2e8f0 100%);
            font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
        }
        
        .edit-room-container {
            max-width: 800px;
            margin: 2rem auto;
            padding: 0 1rem;
        }
        
        .edit-room-card {
            background: var(--luxury-white);
            border-radius: 16px;
            box-shadow: 0 20px 25px -5px rgba(0, 0, 0, 0.1);
            overflow: hidden;
        }
        
        .card-header {
            background: linear-gradient(135deg, var(--luxury-black) 0%, var(--luxury-charcoal) 100%);
            color: var(--luxury-white);
            padding: 2rem;
            text-align: center;
        }
        
        .form-section {
            padding: 2rem;
        }
        
        .form-group {
            margin-bottom: 1.5rem;
        }
        
        .form-label {
            font-weight: 600;
            color: var(--luxury-charcoal);
            margin-bottom: 0.5rem;
        }
        
        .form-control, .form-select {
            border: 2px solid #e2e8f0;
            border-radius: 8px;
            padding: 0.75rem 1rem;
            transition: all 0.2s ease;
        }
        
        .form-control:focus, .form-select:focus {
            border-color: var(--luxury-gold);
            box-shadow: 0 0 0 3px rgba(212, 175, 55, 0.1);
        }
        
        .btn-primary {
            background: var(--luxury-gold);
            border-color: var(--luxury-gold);
            padding: 0.75rem 2rem;
            font-weight: 600;
            border-radius: 8px;
        }
        
        .btn-secondary {
            background: #6b7280;
            border-color: #6b7280;
            padding: 0.75rem 2rem;
            font-weight: 600;
            border-radius: 8px;
        }
        
        .form-check-input:checked {
            background-color: var(--luxury-gold);
            border-color: var(--luxury-gold);
        }
        
        .alert {
            border-radius: 8px;
            border: none;
        }
    </style>
</head>
<body>
    <div class="edit-room-container">
        <div class="edit-room-card">
            <div class="card-header">
                <h2><i class="fas fa-edit me-2"></i>Edit Room <?php echo htmlspecialchars($room['room_number']); ?></h2>
                <p class="mb-0 opacity-75">Update room information and settings</p>
            </div>
            
            <div class="form-section">
                <?php if (isset($error_message)): ?>
                    <div class="alert alert-danger">
                        <i class="fas fa-exclamation-triangle me-2"></i>
                        <?php echo htmlspecialchars($error_message); ?>
                    </div>
                <?php endif; ?>
                
                <form method="POST">
                    <div class="row">
                        <div class="col-md-6">
                            <div class="form-group">
                                <label for="room_number" class="form-label">Room Number *</label>
                                <input type="text" class="form-control" id="room_number" name="room_number" 
                                       value="<?php echo htmlspecialchars($room['room_number']); ?>" required>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="form-group">
                                <label for="category_id" class="form-label">Category *</label>
                                <select class="form-select" id="category_id" name="category_id" required>
                                    <?php foreach ($categories as $category): ?>
                                        <option value="<?php echo $category['category_id']; ?>" 
                                                <?php echo $category['category_id'] == $room['category_id'] ? 'selected' : ''; ?>>
                                            <?php echo htmlspecialchars($category['category_name']); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>
                    </div>
                    
                    <div class="row">
                        <div class="col-md-4">
                            <div class="form-group">
                                <label for="floor_number" class="form-label">Floor Number</label>
                                <input type="number" class="form-control" id="floor_number" name="floor_number" 
                                       value="<?php echo $room['floor_number']; ?>" min="1">
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="form-group">
                                <label for="room_size" class="form-label">Room Size (m²)</label>
                                <input type="number" class="form-control" id="room_size" name="room_size" 
                                       value="<?php echo $room['room_size']; ?>" step="0.1" min="0">
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="form-group">
                                <label for="max_occupancy" class="form-label">Max Occupancy</label>
                                <input type="number" class="form-control" id="max_occupancy" name="max_occupancy" 
                                       value="<?php echo $room['max_occupancy']; ?>" min="1">
                            </div>
                        </div>
                    </div>
                    
                    <div class="row">
                        <div class="col-md-6">
                            <div class="form-group">
                                <label for="bed_type" class="form-label">Bed Type</label>
                                <select class="form-select" id="bed_type" name="bed_type">
                                    <option value="Single" <?php echo $room['bed_type'] == 'Single' ? 'selected' : ''; ?>>Single</option>
                                    <option value="Double" <?php echo $room['bed_type'] == 'Double' ? 'selected' : ''; ?>>Double</option>
                                    <option value="Queen" <?php echo $room['bed_type'] == 'Queen' ? 'selected' : ''; ?>>Queen</option>
                                    <option value="King" <?php echo $room['bed_type'] == 'King' ? 'selected' : ''; ?>>King</option>
                                    <option value="Twin" <?php echo $room['bed_type'] == 'Twin' ? 'selected' : ''; ?>>Twin</option>
                                </select>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="form-group">
                                <label for="base_price" class="form-label">Base Price (GHS)</label>
                                <input type="number" class="form-control" id="base_price" name="base_price" 
                                       value="<?php echo $room['base_price']; ?>" step="0.01" min="0">
                            </div>
                        </div>
                    </div>
                    
                    <div class="row">
                        <div class="col-md-6">
                            <div class="form-group">
                                <label for="maintenance_status" class="form-label">Status</label>
                                <select class="form-select" id="maintenance_status" name="maintenance_status">
                                    <option value="available" <?php echo $room['maintenance_status'] == 'available' ? 'selected' : ''; ?>>Available</option>
                                    <option value="maintenance" <?php echo $room['maintenance_status'] == 'maintenance' ? 'selected' : ''; ?>>Maintenance</option>
                                    <option value="out_of_order" <?php echo $room['maintenance_status'] == 'out_of_order' ? 'selected' : ''; ?>>Out of Order</option>
                                </select>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="form-group">
                                <label class="form-label">Features</label>
                                <div class="d-flex gap-3">
                                    <div class="form-check">
                                        <input class="form-check-input" type="checkbox" id="has_balcony" name="has_balcony" 
                                               <?php echo $room['has_balcony'] ? 'checked' : ''; ?>>
                                        <label class="form-check-label" for="has_balcony">Balcony</label>
                                    </div>
                                    <div class="form-check">
                                        <input class="form-check-input" type="checkbox" id="has_sea_view" name="has_sea_view" 
                                               <?php echo $room['has_sea_view'] ? 'checked' : ''; ?>>
                                        <label class="form-check-label" for="has_sea_view">Sea View</label>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <div class="d-flex gap-3 justify-content-end mt-4">
                        <a href="rooms.php" class="btn btn-secondary">
                            <i class="fas fa-times me-2"></i>Cancel
                        </a>
                        <button type="submit" class="btn btn-primary">
                            <i class="fas fa-save me-2"></i>Update Room
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
