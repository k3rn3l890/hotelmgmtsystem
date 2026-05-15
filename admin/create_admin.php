<?php
/**
 * Admin User Creation Script
 * Run this script once to create or update the admin user
 * Access: http://localhost/booking_hotel/admin/create_admin.php
 */

require_once '../config/config.php';

$message = '';
$error = '';

// Check if admin user already exists
$existing_admin = fetchOne("SELECT * FROM users WHERE email = 'admin@evitahotel.com'");

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $email = 'admin@evitahotel.com';
    $password = 'admin123';
    $password_hash = password_hash($password, PASSWORD_DEFAULT);
    
    if ($existing_admin) {
        // Update existing admin
        $sql = "UPDATE users SET password_hash = ? WHERE email = ?";
        if (executeQuery($sql, [$password_hash, $email])) {
            $message = "Admin password updated successfully!";
        } else {
            $error = "Failed to update admin password.";
        }
    } else {
        // Create new admin
        $sql = "INSERT INTO users (first_name, last_name, email, password_hash, user_type, phone, country) VALUES (?, ?, ?, ?, ?, ?, ?)";
        if (executeQuery($sql, ['Admin', 'User', $email, $password_hash, 'admin', '+233 XXX XXX XXX', 'Ghana'])) {
            $message = "Admin user created successfully!";
        } else {
            $error = "Failed to create admin user.";
        }
    }
}

// Generate current password hash for reference
$current_hash = password_hash('admin123', PASSWORD_DEFAULT);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Create Admin User - <?php echo SITE_NAME; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="../assets/css/style.css" rel="stylesheet">
</head>
<body class="bg-light">
    <div class="container mt-5">
        <div class="row justify-content-center">
            <div class="col-md-6">
                <div class="card shadow">
                    <div class="card-header bg-primary text-white">
                        <h4 class="mb-0">Admin User Management</h4>
                    </div>
                    <div class="card-body">
                        <?php if ($message): ?>
                            <div class="alert alert-success">
                                <i class="fas fa-check-circle me-2"></i><?php echo $message; ?>
                            </div>
                        <?php endif; ?>
                        
                        <?php if ($error): ?>
                            <div class="alert alert-danger">
                                <i class="fas fa-exclamation-circle me-2"></i><?php echo $error; ?>
                            </div>
                        <?php endif; ?>
                        
                        <div class="mb-4">
                            <h5>Current Status:</h5>
                            <?php if ($existing_admin): ?>
                                <div class="alert alert-info">
                                    <strong>Admin user exists:</strong><br>
                                    Email: <?php echo $existing_admin['email']; ?><br>
                                    Name: <?php echo $existing_admin['first_name'] . ' ' . $existing_admin['last_name']; ?><br>
                                    Created: <?php echo $existing_admin['date_created']; ?>
                                </div>
                            <?php else: ?>
                                <div class="alert alert-warning">
                                    <strong>No admin user found.</strong>
                                </div>
                            <?php endif; ?>
                        </div>
                        
                        <div class="mb-4">
                            <h5>Admin Credentials:</h5>
                            <div class="bg-light p-3 rounded">
                                <strong>Email:</strong> admin@evitahotel.com<br>
                                <strong>Password:</strong> admin123
                            </div>
                        </div>
                        
                        <form method="POST">
                            <button type="submit" class="btn btn-primary w-100">
                                <?php echo $existing_admin ? 'Update Admin Password' : 'Create Admin User'; ?>
                            </button>
                        </form>
                        
                        <hr>
                        
                        <div class="text-center">
                            <a href="../auth/login.php" class="btn btn-outline-primary">
                                Go to Login Page
                            </a>
                        </div>
                        
                        <div class="mt-4">
                            <h6>Technical Information:</h6>
                            <small class="text-muted">
                                <strong>Current Hash for 'admin123':</strong><br>
                                <code style="word-break: break-all;"><?php echo $current_hash; ?></code>
                            </small>
                        </div>
                        
                        <div class="mt-3">
                            <small class="text-danger">
                                <strong>Security Note:</strong> Delete this file after creating the admin user for security purposes.
                            </small>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
