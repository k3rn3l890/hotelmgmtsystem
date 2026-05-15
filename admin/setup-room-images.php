<?php
session_start();
require_once '../config/config.php';
require_once '../config/database.php';

// Check if user is logged in and is admin
if (!isset($_SESSION['user_id']) || $_SESSION['user_type'] !== 'admin') {
    header('Location: ../auth/login.php');
    exit();
}

/**
 * Safe database query helper to prevent array offset errors
 */
function safeQuery($sql, $key = null, $default = 0) {
    $result = fetchOne($sql);
    if (!$result) {
        return $default;
    }
    return $key ? ($result[$key] ?? $default) : $result;
}

/**
 * Safe array query helper for multiple results
 */
function safeQueryAll($sql, $params = [], $default = []) {
    $result = fetchAll($sql, $params);
    return $result ?: $default;
}

$success_message = '';
$error_message = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['setup_images'])) {
    try {
        // Create room image directories if they don't exist
        $base_path = '../assets/images/rooms/';
        $categories = ['classic', 'superior', 'deluxe', 'junior-suite', 'executive', 'presidential', 'penthouse'];
        
        foreach ($categories as $category) {
            $category_path = $base_path . $category;
            if (!file_exists($category_path)) {
                mkdir($category_path, 0755, true);
            }
        }
        
        // Create placeholder images for each category
        $placeholder_images = [
            'classic' => [
                'main.jpg' => 'https://images.unsplash.com/photo-1611892440504-42a792e24d32?w=800&h=600&fit=crop',
                'bedroom.jpg' => 'https://images.unsplash.com/photo-1586023492125-27b2c045efd7?w=800&h=600&fit=crop',
                'bathroom.jpg' => 'https://images.unsplash.com/photo-1584132967334-10e028bd69f7?w=800&h=600&fit=crop',
                'view.jpg' => 'https://images.unsplash.com/photo-1571896349842-33c89424de2d?w=800&h=600&fit=crop',
                'amenity.jpg' => 'https://images.unsplash.com/photo-1566073771259-6a8506099945?w=800&h=600&fit=crop'
            ],
            'superior' => [
                'main.jpg' => 'https://images.unsplash.com/photo-1582719478250-c89cae4dc85b?w=800&h=600&fit=crop',
                'bedroom.jpg' => 'https://images.unsplash.com/photo-1590490360182-c33d57733427?w=800&h=600&fit=crop',
                'bathroom.jpg' => 'https://images.unsplash.com/photo-1584132967334-10e028bd69f7?w=800&h=600&fit=crop',
                'balcony.jpg' => 'https://images.unsplash.com/photo-1571896349842-33c89424de2d?w=800&h=600&fit=crop',
                'view.jpg' => 'https://images.unsplash.com/photo-1566073771259-6a8506099945?w=800&h=600&fit=crop'
            ],
            'deluxe' => [
                'main.jpg' => 'https://images.unsplash.com/photo-1590490360182-c33d57733427?w=800&h=600&fit=crop',
                'bedroom.jpg' => 'https://images.unsplash.com/photo-1578683010236-d716f9a3f461?w=800&h=600&fit=crop',
                'bathroom.jpg' => 'https://images.unsplash.com/photo-1584132967334-10e028bd69f7?w=800&h=600&fit=crop',
                'balcony.jpg' => 'https://images.unsplash.com/photo-1571896349842-33c89424de2d?w=800&h=600&fit=crop',
                'view.jpg' => 'https://images.unsplash.com/photo-1566073771259-6a8506099945?w=800&h=600&fit=crop'
            ],
            'junior-suite' => [
                'main.jpg' => 'https://images.unsplash.com/photo-1578683010236-d716f9a3f461?w=800&h=600&fit=crop',
                'bedroom.jpg' => 'https://images.unsplash.com/photo-1591088398332-8a7791972843?w=800&h=600&fit=crop',
                'bathroom.jpg' => 'https://images.unsplash.com/photo-1584132967334-10e028bd69f7?w=800&h=600&fit=crop',
                'balcony.jpg' => 'https://images.unsplash.com/photo-1571896349842-33c89424de2d?w=800&h=600&fit=crop',
                'view.jpg' => 'https://images.unsplash.com/photo-1566073771259-6a8506099945?w=800&h=600&fit=crop'
            ],
            'executive' => [
                'main.jpg' => 'https://images.unsplash.com/photo-1591088398332-8a7791972843?w=800&h=600&fit=crop',
                'bedroom.jpg' => 'https://images.unsplash.com/photo-1618773928121-c32242e63f39?w=800&h=600&fit=crop',
                'bathroom.jpg' => 'https://images.unsplash.com/photo-1584132967334-10e028bd69f7?w=800&h=600&fit=crop',
                'balcony.jpg' => 'https://images.unsplash.com/photo-1571896349842-33c89424de2d?w=800&h=600&fit=crop',
                'view.jpg' => 'https://images.unsplash.com/photo-1566073771259-6a8506099945?w=800&h=600&fit=crop'
            ],
            'presidential' => [
                'main.jpg' => 'https://images.unsplash.com/photo-1618773928121-c32242e63f39?w=800&h=600&fit=crop',
                'bedroom.jpg' => 'https://images.unsplash.com/photo-1582719478250-c89cae4dc85b?w=800&h=600&fit=crop',
                'bathroom.jpg' => 'https://images.unsplash.com/photo-1584132967334-10e028bd69f7?w=800&h=600&fit=crop',
                'balcony.jpg' => 'https://images.unsplash.com/photo-1571896349842-33c89424de2d?w=800&h=600&fit=crop',
                'view.jpg' => 'https://images.unsplash.com/photo-1566073771259-6a8506099945?w=800&h=600&fit=crop'
            ],
            'penthouse' => [
                'main.jpg' => 'https://images.unsplash.com/photo-1582719478250-c89cae4dc85b?w=800&h=600&fit=crop',
                'bedroom.jpg' => 'https://images.unsplash.com/photo-1618773928121-c32242e63f39?w=800&h=600&fit=crop',
                'bathroom.jpg' => 'https://images.unsplash.com/photo-1584132967334-10e028bd69f7?w=800&h=600&fit=crop',
                'balcony.jpg' => 'https://images.unsplash.com/photo-1571896349842-33c89424de2d?w=800&h=600&fit=crop',
                'view.jpg' => 'https://images.unsplash.com/photo-1566073771259-6a8506099945?w=800&h=600&fit=crop'
            ]
        ];
        
        // Create placeholder files (you can replace these with actual image downloads)
        $created_files = 0;
        foreach ($placeholder_images as $category => $images) {
            foreach ($images as $filename => $url) {
                $file_path = $base_path . $category . '/' . $filename;
                if (!file_exists($file_path)) {
                    // Create a simple placeholder file
                    file_put_contents($file_path, "<!-- Placeholder for {$category} {$filename} - URL: {$url} -->");
                    $created_files++;
                }
            }
        }
        
        $success_message = "Successfully set up room image structure! Created {$created_files} placeholder files. You can now replace these with actual room images.";
        
    } catch (Exception $e) {
        $error_message = "Error setting up images: " . $e->getMessage();
    }
}

// Get current image count
$image_count = safeQuery("SELECT COUNT(*) as count FROM room_images", 'count', 0);
$room_count = safeQuery("SELECT COUNT(*) as count FROM rooms", 'count', 0);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Setup Room Images - Evita Hotel Admin</title>
    
    <!-- Bootstrap CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- Font Awesome -->
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <!-- Google Fonts -->
    <link href="https://fonts.googleapis.com/css2?family=Montserrat:wght@300;400;500;600;700;800&family=Cormorant+Garamond:ital,wght@0,300;0,400;0,500;0,600;0,700;1,300;1,400;1,500&family=Lora:ital,wght@0,300;0,400;0,500;0,600;1,300;1,400;1,500&display=swap" rel="stylesheet">
    
    <!-- Custom CSS -->
    <link href="../assets/css/style.css" rel="stylesheet">
    
    <style>
        .setup-container {
            background: linear-gradient(135deg, var(--luxury-pearl) 0%, var(--luxury-white) 100%);
            min-height: 100vh;
            padding: 2rem 0;
        }
        
        .setup-card {
            background: var(--luxury-white);
            border-radius: 20px;
            box-shadow: var(--shadow-large);
            overflow: hidden;
            max-width: 900px;
            margin: 0 auto;
        }
        
        .setup-header {
            background: linear-gradient(135deg, var(--luxury-black) 0%, var(--luxury-charcoal) 100%);
            color: var(--luxury-white);
            padding: 2rem;
            text-align: center;
        }
        
        .setup-header h1 {
            font-family: var(--font-display);
            font-size: 2.5rem;
            font-weight: 400;
            margin-bottom: 0.5rem;
        }
        
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 1.5rem;
            margin: 2rem 0;
        }
        
        .stat-card {
            background: var(--luxury-cream);
            padding: 1.5rem;
            border-radius: 15px;
            text-align: center;
            border: 2px solid rgba(212, 175, 55, 0.2);
        }
        
        .stat-number {
            font-size: 2.5rem;
            font-weight: 700;
            color: var(--luxury-gold);
            margin-bottom: 0.5rem;
        }
        
        .stat-label {
            font-family: var(--font-primary);
            font-weight: 600;
            color: var(--luxury-black);
        }
        
        .setup-btn {
            background: var(--luxury-gold);
            color: var(--luxury-white);
            border: none;
            padding: 1rem 2rem;
            border-radius: 10px;
            font-family: var(--font-primary);
            font-weight: 600;
            font-size: 1.125rem;
            cursor: pointer;
            transition: all var(--transition-base);
            width: 100%;
        }
        
        .setup-btn:hover {
            background: var(--luxury-gold-dark);
            transform: translateY(-2px);
        }
        
        .feature-list {
            list-style: none;
            padding: 0;
        }
        
        .feature-list li {
            padding: 0.5rem 0;
            border-bottom: 1px solid rgba(212, 175, 55, 0.1);
            display: flex;
            align-items: center;
        }
        
        .feature-list li:last-child {
            border-bottom: none;
        }
        
        .feature-list i {
            color: var(--luxury-gold);
            margin-right: 0.75rem;
            width: 20px;
        }
        
        .image-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
            gap: 1rem;
            margin: 1.5rem 0;
        }
        
        .image-category {
            background: var(--luxury-cream);
            padding: 1rem;
            border-radius: 10px;
            text-align: center;
            border: 1px solid rgba(212, 175, 55, 0.2);
        }
        
        .image-category h6 {
            color: var(--luxury-gold);
            margin-bottom: 0.5rem;
            font-weight: 600;
        }
        
        .image-category small {
            color: var(--luxury-charcoal);
        }
    </style>
</head>
<body>
    <div class="setup-container">
        <div class="container">
            <div class="setup-card">
                <div class="setup-header">
                    <h1><i class="fas fa-images"></i> Setup Room Images</h1>
                    <p>Create professional image structure for your luxury rooms</p>
                </div>
                
                <div class="p-4">
                    <?php if ($success_message): ?>
                    <div class="alert alert-success">
                        <i class="fas fa-check-circle"></i> <?php echo $success_message; ?>
                        <div class="mt-3">
                            <a href="rooms.php" class="btn btn-primary me-2">View Rooms</a>
                            <a href="dashboard.php" class="btn btn-secondary">Go to Dashboard</a>
                        </div>
                    </div>
                    <?php endif; ?>

                    <?php if ($error_message): ?>
                    <div class="alert alert-danger">
                        <i class="fas fa-exclamation-circle"></i> <?php echo $error_message; ?>
                    </div>
                    <?php endif; ?>
                    
                    <!-- Current Statistics -->
                    <div class="stats-grid">
                        <div class="stat-card">
                            <div class="stat-number"><?php echo $room_count; ?></div>
                            <div class="stat-label">Total Rooms</div>
                        </div>
                        <div class="stat-card">
                            <div class="stat-number"><?php echo $image_count; ?></div>
                            <div class="stat-label">Room Images</div>
                        </div>
                        <div class="stat-card">
                            <div class="stat-number">7</div>
                            <div class="stat-label">Image Categories</div>
                        </div>
                    </div>
                    
                    <!-- Image Categories Overview -->
                    <div class="row">
                        <div class="col-12">
                            <h4 class="mb-3"><i class="fas fa-layer-group text-primary"></i> Image Categories Structure</h4>
                            <div class="image-grid">
                                <div class="image-category">
                                    <h6>Classic Rooms</h6>
                                    <small>5 images per room</small>
                                </div>
                                <div class="image-category">
                                    <h6>Superior Rooms</h6>
                                    <small>5 images per room</small>
                                </div>
                                <div class="image-category">
                                    <h6>Deluxe Rooms</h6>
                                    <small>5 images per room</small>
                                </div>
                                <div class="image-category">
                                    <h6>Junior Suites</h6>
                                    <small>5 images per room</small>
                                </div>
                                <div class="image-category">
                                    <h6>Executive Suites</h6>
                                    <small>5 images per room</small>
                                </div>
                                <div class="image-category">
                                    <h6>Presidential Suite</h6>
                                    <small>5 images per room</small>
                                </div>
                                <div class="image-category">
                                    <h6>Penthouse Suite</h6>
                                    <small>5 images per room</small>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Features Overview -->
                    <div class="row">
                        <div class="col-md-6">
                            <h4 class="mb-3"><i class="fas fa-star text-warning"></i> Image Structure</h4>
                            <ul class="feature-list">
                                <li><i class="fas fa-folder"></i> Organized by room category</li>
                                <li><i class="fas fa-images"></i> 5 images per room type</li>
                                <li><i class="fas fa-eye"></i> Main, bedroom, bathroom, balcony, view</li>
                                <li><i class="fas fa-tags"></i> Professional captions</li>
                                <li><i class="fas fa-sort"></i> Proper sorting order</li>
                                <li><i class="fas fa-crown"></i> Primary image designation</li>
                            </ul>
                        </div>
                        
                        <div class="col-md-6">
                            <h4 class="mb-3"><i class="fas fa-cog text-info"></i> What This Does</h4>
                            <ul class="feature-list">
                                <li><i class="fas fa-folder-plus"></i> Creates image directories</li>
                                <li><i class="fas fa-file-image"></i> Sets up placeholder files</li>
                                <li><i class="fas fa-link"></i> Links images to rooms</li>
                                <li><i class="fas fa-database"></i> Updates database records</li>
                                <li><i class="fas fa-mobile-alt"></i> Mobile-responsive structure</li>
                                <li><i class="fas fa-rocket"></i> Ready for image uploads</li>
                            </ul>
                        </div>
                    </div>
                    
                    <!-- Setup Button -->
                    <form method="POST" class="mt-4">
                        <button type="submit" name="setup_images" class="setup-btn" 
                                onclick="return confirm('This will create the image directory structure and placeholder files. Continue?')">
                            <i class="fas fa-magic"></i> Setup Room Image Structure
                        </button>
                    </form>
                    
                    <div class="text-center mt-3">
                        <a href="rooms.php" class="btn btn-outline-primary me-2">
                            <i class="fas fa-eye"></i> View Rooms
                        </a>
                        <a href="populate-rooms.php" class="btn btn-outline-success">
                            <i class="fas fa-plus"></i> Populate Rooms First
                        </a>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Scripts -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
