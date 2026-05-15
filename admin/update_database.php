<?php
/**
 * Database Update Script for Admin Features
 * Run this once to add admin notification functionality to existing installations
 */

require_once '../config/config.php';

// Ensure admin access
if (!isAdmin()) {
    die('Access denied. Admin privileges required.');
}

$updates = [];
$errors = [];

// Check and add admin tracking columns
$tables_to_update = [
    'bookings' => 'admin_viewed',
    'reviews' => 'admin_notified', 
    'payments' => 'admin_viewed'
];

foreach ($tables_to_update as $table => $column) {
    try {
        // Check if column exists
        $result = fetchOne("SHOW COLUMNS FROM {$table} LIKE '{$column}'");
        
        if (!$result) {
            // Add the column
            $sql = "ALTER TABLE {$table} ADD COLUMN {$column} TINYINT(1) DEFAULT 0";
            if (executeQuery($sql)) {
                $updates[] = "Added {$column} column to {$table} table";
            } else {
                $errors[] = "Failed to add {$column} column to {$table} table";
            }
        } else {
            $updates[] = "Column {$column} already exists in {$table} table";
        }
    } catch (Exception $e) {
        $errors[] = "Error updating {$table} table: " . $e->getMessage();
    }
}

// Add default hotel settings if they don't exist
$default_settings = [
    'maintenance_mode' => '0',
    'auto_confirm_bookings' => '0',
    'email_notifications' => '1',
    'sms_notifications' => '0'
];

foreach ($default_settings as $key => $value) {
    try {
        $existing = fetchOne("SELECT * FROM hotel_settings WHERE setting_key = ?", [$key]);
        
        if (!$existing) {
            if (executeQuery("INSERT INTO hotel_settings (setting_key, setting_value) VALUES (?, ?)", [$key, $value])) {
                $updates[] = "Added default setting: {$key}";
            } else {
                $errors[] = "Failed to add default setting: {$key}";
            }
        } else {
            $updates[] = "Setting {$key} already exists";
        }
    } catch (Exception $e) {
        $errors[] = "Error adding setting {$key}: " . $e->getMessage();
    }
}

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Database Update - <?php echo SITE_NAME; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="../assets/css/style.css" rel="stylesheet">
</head>
<body class="bg-light">
    <div class="container mt-5">
        <div class="row justify-content-center">
            <div class="col-md-8">
                <div class="card shadow">
                    <div class="card-header bg-primary text-white">
                        <h4 class="mb-0">Database Update Results</h4>
                    </div>
                    <div class="card-body">
                        <?php if (!empty($updates)): ?>
                            <div class="alert alert-success">
                                <h5><i class="fas fa-check-circle me-2"></i>Updates Applied:</h5>
                                <ul class="mb-0">
                                    <?php foreach ($updates as $update): ?>
                                        <li><?php echo htmlspecialchars($update); ?></li>
                                    <?php endforeach; ?>
                                </ul>
                            </div>
                        <?php endif; ?>
                        
                        <?php if (!empty($errors)): ?>
                            <div class="alert alert-danger">
                                <h5><i class="fas fa-exclamation-triangle me-2"></i>Errors:</h5>
                                <ul class="mb-0">
                                    <?php foreach ($errors as $error): ?>
                                        <li><?php echo htmlspecialchars($error); ?></li>
                                    <?php endforeach; ?>
                                </ul>
                            </div>
                        <?php endif; ?>
                        
                        <div class="mt-4">
                            <h5>What was updated:</h5>
                            <ul>
                                <li><strong>Admin Tracking:</strong> Added columns to track admin views for notifications</li>
                                <li><strong>Hotel Settings:</strong> Added default settings for admin quick toggles</li>
                                <li><strong>Notification System:</strong> Database structure ready for real-time notifications</li>
                            </ul>
                        </div>
                        
                        <div class="mt-4 text-center">
                            <a href="dashboard.php" class="btn btn-primary">
                                <i class="fas fa-tachometer-alt me-2"></i>Go to Dashboard
                            </a>
                            <a href="../index.php" class="btn btn-outline-primary ms-2">
                                <i class="fas fa-home me-2"></i>View Website
                            </a>
                        </div>
                        
                        <div class="mt-4">
                            <div class="alert alert-warning">
                                <strong>Security Note:</strong> Delete this file after running the update for security purposes.
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
