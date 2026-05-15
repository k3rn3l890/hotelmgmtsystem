<?php
session_start();
require_once '../config/database.php';

// Check if user is logged in and is admin
if (!isset($_SESSION['user_id'])) {
    header('Location: ../auth/login.php');
    exit;
}

$user_type = $_SESSION['user_type'] ?? $_SESSION['role'] ?? $_SESSION['user_role'] ?? 'guest';
if ($user_type !== 'admin') {
    header('Location: ../auth/login.php');
    exit;
}

$success_message = '';
$error_message = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['create_table'])) {
    try {
        $pdo = (new Database())->getConnection();
        
        // Create room_images table
        $sql = "
        CREATE TABLE IF NOT EXISTS room_images (
            image_id INT AUTO_INCREMENT PRIMARY KEY,
            room_id INT NOT NULL,
            image_url VARCHAR(500) NOT NULL,
            image_caption VARCHAR(255) DEFAULT NULL,
            is_primary BOOLEAN DEFAULT FALSE,
            image_order INT DEFAULT 0,
            file_size INT DEFAULT NULL,
            width INT DEFAULT NULL,
            height INT DEFAULT NULL,
            upload_date TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_date TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            FOREIGN KEY (room_id) REFERENCES rooms(room_id) ON DELETE CASCADE,
            INDEX idx_room_id (room_id),
            INDEX idx_is_primary (is_primary),
            INDEX idx_image_order (image_order)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ";
        
        $pdo->exec($sql);
        
        // Create uploads directory structure
        $upload_base_dir = '../uploads/rooms/';
        if (!file_exists($upload_base_dir)) {
            mkdir($upload_base_dir, 0755, true);
        }
        
        // Create .htaccess file for security
        $htaccess_content = "
# Prevent direct access to PHP files
<Files *.php>
    Order Deny,Allow
    Deny from all
</Files>

# Allow image files
<FilesMatch \"\.(jpg|jpeg|png|gif|webp)$\">
    Order Allow,Deny
    Allow from all
</FilesMatch>

# Prevent directory browsing
Options -Indexes
        ";
        
        file_put_contents($upload_base_dir . '.htaccess', trim($htaccess_content));
        
        $success_message = "Room images table and upload directory created successfully!";
        
    } catch (Exception $e) {
        $error_message = "Error creating room images table: " . $e->getMessage();
    }
}

// Check if table exists
try {
    $pdo = (new Database())->getConnection();
    $stmt = $pdo->query("SHOW TABLES LIKE 'room_images'");
    $table_exists = $stmt->rowCount() > 0;
    
    if ($table_exists) {
        // Get table info
        $stmt = $pdo->query("DESCRIBE room_images");
        $columns = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        // Get record count
        $stmt = $pdo->query("SELECT COUNT(*) FROM room_images");
        $record_count = $stmt->fetchColumn();
    }
} catch (Exception $e) {
    $error_message = "Database error: " . $e->getMessage();
    $table_exists = false;
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Create Room Images Table - Hotel Admin</title>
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
        
        .setup-container {
            max-width: 900px;
            margin: 2rem auto;
            padding: 0 1rem;
        }
        
        .setup-card {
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
        
        .btn-create {
            background: var(--luxury-gold);
            border-color: var(--luxury-gold);
            color: var(--luxury-white);
            padding: 0.75rem 2rem;
            font-weight: 600;
            border-radius: 8px;
        }
        
        .btn-create:hover {
            background: #B8941F;
            border-color: #B8941F;
            color: var(--luxury-white);
        }
        
        .table-info {
            background: #f8fafc;
            border-radius: 8px;
            padding: 1rem;
            margin: 1rem 0;
        }
    </style>
</head>
<body>
    <div class="setup-container">
        <div class="setup-card">
            <div class="card-header">
                <h2><i class="fas fa-database me-2"></i>Room Images Database Setup</h2>
                <p class="mb-0 opacity-75">Create the database table for room image management</p>
            </div>
            
            <div class="p-4">
                <?php if ($success_message): ?>
                    <div class="alert alert-success">
                        <i class="fas fa-check-circle me-2"></i>
                        <?php echo $success_message; ?>
                        <div class="mt-3">
                            <a href="rooms.php" class="btn btn-primary me-2">
                                <i class="fas fa-door-open me-2"></i>Go to Room Management
                            </a>
                            <a href="dashboard.php" class="btn btn-secondary">
                                <i class="fas fa-tachometer-alt me-2"></i>Dashboard
                            </a>
                        </div>
                    </div>
                <?php endif; ?>
                
                <?php if ($error_message): ?>
                    <div class="alert alert-danger">
                        <i class="fas fa-exclamation-triangle me-2"></i>
                        <?php echo $error_message; ?>
                    </div>
                <?php endif; ?>
                
                <?php if (isset($table_exists)): ?>
                    <?php if ($table_exists): ?>
                        <div class="alert alert-info">
                            <h5><i class="fas fa-info-circle"></i> Table Already Exists</h5>
                            <p>The room_images table is already created and ready to use.</p>
                            
                            <div class="table-info">
                                <h6>Table Information:</h6>
                                <ul>
                                    <li><strong>Columns:</strong> <?php echo count($columns); ?></li>
                                    <li><strong>Records:</strong> <?php echo $record_count; ?> images</li>
                                    <li><strong>Upload Directory:</strong> uploads/rooms/</li>
                                </ul>
                            </div>
                            
                            <a href="rooms.php" class="btn btn-primary">
                                <i class="fas fa-door-open me-2"></i>Go to Room Management
                            </a>
                        </div>
                    <?php else: ?>
                        <div class="alert alert-warning">
                            <h5><i class="fas fa-exclamation-triangle"></i> Table Not Found</h5>
                            <p>The room_images table doesn't exist yet. Click below to create it:</p>
                            
                            <h6>What will be created:</h6>
                            <ul>
                                <li><strong>room_images table</strong> - Store image metadata</li>
                                <li><strong>Upload directory</strong> - File storage structure</li>
                                <li><strong>Security files</strong> - .htaccess protection</li>
                                <li><strong>Foreign key constraints</strong> - Data integrity</li>
                            </ul>
                        </div>
                        
                        <form method="POST" class="text-center">
                            <button type="submit" name="create_table" class="btn btn-create btn-lg" 
                                    onclick="return confirm('This will create the room_images table and upload directory. Continue?')">
                                <i class="fas fa-plus me-2"></i>Create Room Images Table
                            </button>
                        </form>
                    <?php endif; ?>
                <?php endif; ?>
                
                <div class="mt-4">
                    <h6>Features Enabled:</h6>
                    <div class="row">
                        <div class="col-md-6">
                            <ul class="list-unstyled">
                                <li><i class="fas fa-check text-success me-2"></i>Multiple images per room</li>
                                <li><i class="fas fa-check text-success me-2"></i>Primary image selection</li>
                                <li><i class="fas fa-check text-success me-2"></i>Image ordering</li>
                                <li><i class="fas fa-check text-success me-2"></i>Drag & drop upload</li>
                            </ul>
                        </div>
                        <div class="col-md-6">
                            <ul class="list-unstyled">
                                <li><i class="fas fa-check text-success me-2"></i>Automatic thumbnails</li>
                                <li><i class="fas fa-check text-success me-2"></i>File size validation</li>
                                <li><i class="fas fa-check text-success me-2"></i>Image metadata storage</li>
                                <li><i class="fas fa-check text-success me-2"></i>Secure file handling</li>
                            </ul>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
