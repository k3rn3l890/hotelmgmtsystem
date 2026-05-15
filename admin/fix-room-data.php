<?php
session_start();
require_once '../config/database.php';
require_once '../config/config.php';

// Check if user is logged in and is admin
if (!isset($_SESSION['user_id']) || $_SESSION['user_type'] !== 'admin') {
    header('Location: ../auth/login.php');
    exit;
}

$success_message = '';
$error_message = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['fix_rooms'])) {
    try {
        $pdo = (new Database())->getConnection();
        $pdo->beginTransaction();
        
        // First, check what columns exist in the rooms table
        $columns_result = $pdo->query("DESCRIBE rooms");
        $existing_columns = [];
        while ($row = $columns_result->fetch()) {
            $existing_columns[] = $row['Field'];
        }
        
        // Add missing columns if they don't exist
        $required_columns = [
            'max_occupancy' => 'INT DEFAULT 2',
            'base_price' => 'DECIMAL(10,2) DEFAULT 0.00',
            'has_balcony' => 'BOOLEAN DEFAULT FALSE',
            'has_sea_view' => 'BOOLEAN DEFAULT FALSE',
            'maintenance_status' => "ENUM('available', 'maintenance', 'out_of_order') DEFAULT 'available'",
            'created_at' => 'TIMESTAMP DEFAULT CURRENT_TIMESTAMP',
            'updated_at' => 'TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP'
        ];
        
        foreach ($required_columns as $column => $definition) {
            if (!in_array($column, $existing_columns)) {
                $pdo->exec("ALTER TABLE rooms ADD COLUMN {$column} {$definition}");
            }
        }
        
        // Update existing rooms with missing data based on their category
        $category_defaults = [
            'Classic Room' => ['max_occupancy' => 2, 'base_price' => 180.00, 'has_balcony' => 0, 'has_sea_view' => 0],
            'Superior Room' => ['max_occupancy' => 3, 'base_price' => 280.00, 'has_balcony' => 1, 'has_sea_view' => 1],
            'Deluxe Room' => ['max_occupancy' => 4, 'base_price' => 450.00, 'has_balcony' => 1, 'has_sea_view' => 1],
            'Junior Suite' => ['max_occupancy' => 4, 'base_price' => 680.00, 'has_balcony' => 1, 'has_sea_view' => 1],
            'Executive Suite' => ['max_occupancy' => 6, 'base_price' => 980.00, 'has_balcony' => 1, 'has_sea_view' => 1],
            'Presidential Suite' => ['max_occupancy' => 8, 'base_price' => 1200.00, 'has_balcony' => 1, 'has_sea_view' => 1],
            'Penthouse Suite' => ['max_occupancy' => 10, 'base_price' => 1800.00, 'has_balcony' => 1, 'has_sea_view' => 1]
        ];
        
        // Get all rooms with their categories
        $rooms_stmt = $pdo->prepare("
            SELECT r.room_id, r.room_number, r.floor_number, rc.category_name 
            FROM rooms r 
            LEFT JOIN room_categories rc ON r.category_id = rc.category_id
        ");
        $rooms_stmt->execute();
        $rooms = $rooms_stmt->fetchAll(PDO::FETCH_ASSOC);
        
        $update_stmt = $pdo->prepare("
            UPDATE rooms SET 
                max_occupancy = ?, 
                base_price = ?, 
                has_balcony = ?, 
                has_sea_view = ?,
                maintenance_status = 'available',
                updated_at = NOW()
            WHERE room_id = ?
        ");
        
        $updated_count = 0;
        foreach ($rooms as $room) {
            $category_name = $room['category_name'];
            $defaults = $category_defaults[$category_name] ?? $category_defaults['Classic Room'];
            
            // Adjust balcony and sea view based on floor
            $has_balcony = $defaults['has_balcony'];
            $has_sea_view = $defaults['has_sea_view'];
            
            // Higher floors more likely to have sea view
            if ($room['floor_number'] >= 3) {
                $has_sea_view = 1;
            }
            if ($room['floor_number'] >= 2) {
                $has_balcony = 1;
            }
            
            $update_stmt->execute([
                $defaults['max_occupancy'],
                $defaults['base_price'],
                $has_balcony,
                $has_sea_view,
                $room['room_id']
            ]);
            $updated_count++;
        }
        
        // Clean up bed types (remove "Bed" suffix)
        $pdo->exec("UPDATE rooms SET bed_type = REPLACE(bed_type, ' Bed', '') WHERE bed_type LIKE '% Bed'");
        $pdo->exec("UPDATE rooms SET bed_type = REPLACE(bed_type, ' Beds', '') WHERE bed_type LIKE '% Beds'");
        
        $pdo->commit();
        $success_message = "Successfully updated {$updated_count} rooms with missing data! All rooms now have proper max_occupancy, base_price, balcony/sea_view status, and maintenance_status fields.";
        
    } catch (Exception $e) {
        if (isset($pdo)) {
            $pdo->rollBack();
        }
        $error_message = "Error fixing room data: " . $e->getMessage();
    }
}

// Get current room count and check for missing data
try {
    $pdo = (new Database())->getConnection();
    
    $room_count = $pdo->query("SELECT COUNT(*) FROM rooms")->fetchColumn();
    
    // Check for rooms with missing data
    $missing_data_count = $pdo->query("
        SELECT COUNT(*) FROM rooms 
        WHERE max_occupancy IS NULL 
           OR base_price IS NULL 
           OR has_balcony IS NULL 
           OR has_sea_view IS NULL 
           OR maintenance_status IS NULL
    ")->fetchColumn();
    
    // Get sample room data
    $sample_rooms = $pdo->query("
        SELECT r.room_number, r.max_occupancy, r.base_price, r.has_balcony, r.has_sea_view, r.maintenance_status, rc.category_name
        FROM rooms r 
        LEFT JOIN room_categories rc ON r.category_id = rc.category_id 
        LIMIT 5
    ")->fetchAll(PDO::FETCH_ASSOC);
    
} catch (Exception $e) {
    $error_message = "Database error: " . $e->getMessage();
    $room_count = 0;
    $missing_data_count = 0;
    $sample_rooms = [];
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Fix Room Data - Hotel Admin</title>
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
        
        .fix-container {
            max-width: 900px;
            margin: 2rem auto;
            padding: 0 1rem;
        }
        
        .fix-card {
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
        
        .stats-row {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 1rem;
            margin: 2rem 0;
        }
        
        .stat-card {
            background: #f8fafc;
            padding: 1.5rem;
            border-radius: 12px;
            text-align: center;
            border: 2px solid #e2e8f0;
        }
        
        .stat-number {
            font-size: 2rem;
            font-weight: 700;
            color: var(--luxury-gold);
        }
        
        .btn-fix {
            background: var(--luxury-gold);
            border-color: var(--luxury-gold);
            color: var(--luxury-white);
            padding: 0.75rem 2rem;
            font-weight: 600;
            border-radius: 8px;
        }
        
        .btn-fix:hover {
            background: #B8941F;
            border-color: #B8941F;
            color: var(--luxury-white);
        }
    </style>
</head>
<body>
    <div class="fix-container">
        <div class="fix-card">
            <div class="card-header">
                <h2><i class="fas fa-tools me-2"></i>Fix Room Data Structure</h2>
                <p class="mb-0 opacity-75">Update existing rooms with missing required fields for the edit system</p>
            </div>
            
            <div class="p-4">
                <?php if ($success_message): ?>
                    <div class="alert alert-success">
                        <i class="fas fa-check-circle me-2"></i>
                        <?php echo $success_message; ?>
                        <div class="mt-3">
                            <a href="rooms.php" class="btn btn-primary me-2">
                                <i class="fas fa-eye me-2"></i>View Rooms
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
                
                <div class="stats-row">
                    <div class="stat-card">
                        <div class="stat-number"><?php echo $room_count; ?></div>
                        <div class="stat-label">Total Rooms</div>
                    </div>
                    <div class="stat-card">
                        <div class="stat-number"><?php echo $missing_data_count; ?></div>
                        <div class="stat-label">Rooms Missing Data</div>
                    </div>
                </div>
                
                <?php if ($missing_data_count > 0): ?>
                    <div class="alert alert-warning">
                        <h5><i class="fas fa-exclamation-triangle"></i> Data Issues Found</h5>
                        <p>Found <?php echo $missing_data_count; ?> rooms with missing required fields. The edit system needs these fields to work properly:</p>
                        <ul>
                            <li><strong>max_occupancy</strong> - Maximum number of guests</li>
                            <li><strong>base_price</strong> - Room price per night</li>
                            <li><strong>has_balcony</strong> - Balcony availability</li>
                            <li><strong>has_sea_view</strong> - Sea view availability</li>
                            <li><strong>maintenance_status</strong> - Room availability status</li>
                        </ul>
                    </div>
                    
                    <form method="POST" class="text-center">
                        <button type="submit" name="fix_rooms" class="btn btn-fix btn-lg" 
                                onclick="return confirm('This will update all rooms with missing data based on their category. Continue?')">
                            <i class="fas fa-magic me-2"></i>Fix Room Data Structure
                        </button>
                    </form>
                <?php else: ?>
                    <div class="alert alert-success">
                        <h5><i class="fas fa-check-circle"></i> All Good!</h5>
                        <p>All rooms have the required data fields. The edit system should work properly.</p>
                        <a href="rooms.php" class="btn btn-primary">
                            <i class="fas fa-eye me-2"></i>View Rooms
                        </a>
                    </div>
                <?php endif; ?>
                
                <?php if (!empty($sample_rooms)): ?>
                    <div class="mt-4">
                        <h5>Sample Room Data:</h5>
                        <div class="table-responsive">
                            <table class="table table-sm">
                                <thead>
                                    <tr>
                                        <th>Room</th>
                                        <th>Category</th>
                                        <th>Max Occupancy</th>
                                        <th>Base Price</th>
                                        <th>Balcony</th>
                                        <th>Sea View</th>
                                        <th>Status</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($sample_rooms as $room): ?>
                                        <tr>
                                            <td><?php echo htmlspecialchars($room['room_number']); ?></td>
                                            <td><?php echo htmlspecialchars($room['category_name']); ?></td>
                                            <td><?php echo $room['max_occupancy'] ?? '<span class="text-danger">NULL</span>'; ?></td>
                                            <td><?php echo $room['base_price'] ? 'GHS ' . number_format($room['base_price'], 0) : '<span class="text-danger">NULL</span>'; ?></td>
                                            <td><?php echo $room['has_balcony'] !== null ? ($room['has_balcony'] ? 'Yes' : 'No') : '<span class="text-danger">NULL</span>'; ?></td>
                                            <td><?php echo $room['has_sea_view'] !== null ? ($room['has_sea_view'] ? 'Yes' : 'No') : '<span class="text-danger">NULL</span>'; ?></td>
                                            <td><?php echo $room['maintenance_status'] ?? '<span class="text-danger">NULL</span>'; ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
    
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
