<?php
/**
 * Sample Data Cleanup Script
 * Removes all sample/mock data from the database to ensure only real user data is displayed
 */

require_once '../config/config.php';

// Ensure admin access
if (!isAdmin()) {
    die('Access denied. Admin privileges required.');
}

$cleanup_actions = [];
$errors = [];

try {
    // Start transaction
    $pdo = getConnection();
    $pdo->beginTransaction();
    
    // 1. Remove sample bookings (if any were created for testing)
    $sample_bookings = executeQuery("
        DELETE FROM bookings 
        WHERE confirmation_code LIKE 'SAMPLE%' 
        OR confirmation_code LIKE 'TEST%'
        OR confirmation_code LIKE 'DEMO%'
    ");
    if ($sample_bookings) {
        $cleanup_actions[] = "Removed sample booking records";
    }
    
    // 2. Remove sample reviews (if any were created for testing)
    $sample_reviews = executeQuery("
        DELETE FROM reviews 
        WHERE review_text LIKE '%sample%' 
        OR review_text LIKE '%test%'
        OR review_text LIKE '%demo%'
        OR review_title LIKE '%Sample%'
        OR review_title LIKE '%Test%'
        OR review_title LIKE '%Demo%'
    ");
    if ($sample_reviews) {
        $cleanup_actions[] = "Removed sample review records";
    }
    
    // 3. Remove sample users (keep admin users)
    $sample_users = executeQuery("
        DELETE FROM users 
        WHERE user_type = 'guest' 
        AND (
            email LIKE '%sample%' 
            OR email LIKE '%test%'
            OR email LIKE '%demo%'
            OR email LIKE '%example%'
            OR first_name LIKE '%Sample%'
            OR first_name LIKE '%Test%'
            OR first_name LIKE '%Demo%'
        )
    ");
    if ($sample_users) {
        $cleanup_actions[] = "Removed sample user accounts";
    }
    
    // 4. Remove sample payments (if any were created for testing)
    $sample_payments = executeQuery("
        DELETE FROM payments 
        WHERE payment_reference LIKE '%SAMPLE%' 
        OR payment_reference LIKE '%TEST%'
        OR payment_reference LIKE '%DEMO%'
    ");
    if ($sample_payments) {
        $cleanup_actions[] = "Removed sample payment records";
    }
    
    // 5. Reset admin tracking flags to ensure fresh start
    executeQuery("UPDATE bookings SET admin_viewed = 0 WHERE admin_viewed = 1");
    executeQuery("UPDATE reviews SET admin_notified = 0 WHERE admin_notified = 1");
    executeQuery("UPDATE payments SET admin_viewed = 0 WHERE admin_viewed = 1");
    $cleanup_actions[] = "Reset admin tracking flags for fresh notifications";
    
    // 6. Clean up any orphaned records
    $orphaned_bookings = executeQuery("
        DELETE b FROM bookings b 
        LEFT JOIN users u ON b.user_id = u.user_id 
        WHERE u.user_id IS NULL
    ");
    if ($orphaned_bookings) {
        $cleanup_actions[] = "Removed orphaned booking records";
    }
    
    $orphaned_reviews = executeQuery("
        DELETE r FROM reviews r 
        LEFT JOIN users u ON r.user_id = u.user_id 
        WHERE u.user_id IS NULL
    ");
    if ($orphaned_reviews) {
        $cleanup_actions[] = "Removed orphaned review records";
    }
    
    // 7. Ensure all rooms are properly configured
    executeQuery("
        UPDATE rooms 
        SET is_available = 1, maintenance_status = 'available' 
        WHERE maintenance_status IS NULL OR maintenance_status = ''
    ");
    $cleanup_actions[] = "Updated room availability status";
    
    // 8. Clean up any test hotel settings
    executeQuery("
        DELETE FROM hotel_settings 
        WHERE setting_key LIKE '%test%' 
        OR setting_key LIKE '%sample%'
        OR setting_key LIKE '%demo%'
    ");
    $cleanup_actions[] = "Removed test hotel settings";
    
    // Commit transaction
    $pdo->commit();
    
    // Get current real data counts
    $real_bookings = fetchOne("SELECT COUNT(*) as count FROM bookings")['count'];
    $real_users = fetchOne("SELECT COUNT(*) as count FROM users WHERE user_type = 'guest'")['count'];
    $real_reviews = fetchOne("SELECT COUNT(*) as count FROM reviews")['count'];
    $real_payments = fetchOne("SELECT COUNT(*) as count FROM payments")['count'];
    
} catch (Exception $e) {
    $pdo->rollBack();
    $errors[] = "Database error: " . $e->getMessage();
}

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Sample Data Cleanup - <?php echo SITE_NAME; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <link href="../assets/css/style.css" rel="stylesheet">
</head>
<body class="bg-light">
    <div class="container mt-5">
        <div class="row justify-content-center">
            <div class="col-md-10">
                <div class="card shadow">
                    <div class="card-header bg-success text-white">
                        <h4 class="mb-0">
                            <i class="fas fa-broom me-2"></i>
                            Sample Data Cleanup Complete
                        </h4>
                    </div>
                    <div class="card-body">
                        <?php if (!empty($cleanup_actions)): ?>
                            <div class="alert alert-success">
                                <h5><i class="fas fa-check-circle me-2"></i>Cleanup Actions Performed:</h5>
                                <ul class="mb-0">
                                    <?php foreach ($cleanup_actions as $action): ?>
                                        <li><?php echo htmlspecialchars($action); ?></li>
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
                        
                        <div class="row mt-4">
                            <div class="col-md-6">
                                <h5>Current Real Data Summary:</h5>
                                <div class="list-group">
                                    <div class="list-group-item d-flex justify-content-between align-items-center">
                                        <span><i class="fas fa-calendar-check me-2 text-primary"></i>Real Bookings</span>
                                        <span class="badge bg-primary rounded-pill"><?php echo $real_bookings; ?></span>
                                    </div>
                                    <div class="list-group-item d-flex justify-content-between align-items-center">
                                        <span><i class="fas fa-users me-2 text-success"></i>Real Guests</span>
                                        <span class="badge bg-success rounded-pill"><?php echo $real_users; ?></span>
                                    </div>
                                    <div class="list-group-item d-flex justify-content-between align-items-center">
                                        <span><i class="fas fa-star me-2 text-warning"></i>Real Reviews</span>
                                        <span class="badge bg-warning rounded-pill"><?php echo $real_reviews; ?></span>
                                    </div>
                                    <div class="list-group-item d-flex justify-content-between align-items-center">
                                        <span><i class="fas fa-credit-card me-2 text-info"></i>Real Payments</span>
                                        <span class="badge bg-info rounded-pill"><?php echo $real_payments; ?></span>
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <h5>What Was Cleaned:</h5>
                                <ul class="list-unstyled">
                                    <li><i class="fas fa-trash text-danger me-2"></i>Sample booking records</li>
                                    <li><i class="fas fa-trash text-danger me-2"></i>Test user accounts</li>
                                    <li><i class="fas fa-trash text-danger me-2"></i>Demo review entries</li>
                                    <li><i class="fas fa-trash text-danger me-2"></i>Mock payment data</li>
                                    <li><i class="fas fa-refresh text-primary me-2"></i>Admin tracking flags</li>
                                    <li><i class="fas fa-unlink text-warning me-2"></i>Orphaned records</li>
                                </ul>
                            </div>
                        </div>
                        
                        <div class="alert alert-info mt-4">
                            <h6><i class="fas fa-info-circle me-2"></i>Important Notes:</h6>
                            <ul class="mb-0">
                                <li>The admin dashboard now displays only real data from actual users</li>
                                <li>All trend calculations are based on genuine booking and user activity</li>
                                <li>Notification counts reflect actual unread items</li>
                                <li>Charts and analytics show real performance metrics</li>
                                <li>If you see zero values, it means no real data exists yet</li>
                            </ul>
                        </div>
                        
                        <div class="mt-4 text-center">
                            <a href="dashboard.php" class="btn btn-primary btn-lg">
                                <i class="fas fa-tachometer-alt me-2"></i>View Clean Dashboard
                            </a>
                            <a href="../index.php" class="btn btn-outline-primary btn-lg ms-2">
                                <i class="fas fa-home me-2"></i>View Website
                            </a>
                        </div>
                        
                        <div class="mt-4">
                            <div class="alert alert-warning">
                                <strong>Security Note:</strong> Delete this cleanup script after use for security purposes.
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
