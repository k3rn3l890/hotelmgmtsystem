<?php
require_once '../config/config.php';
requireAdmin();

// Get current admin user data
$admin_id = $_SESSION['user_id'] ?? null;
if (!$admin_id) {
    header('Location: ../auth/login.php');
    exit();
}

$admin = fetchOne("SELECT * FROM users WHERE user_id = ? AND user_type = 'admin'", [$admin_id]);
if (!$admin) {
    header('Location: ../auth/login.php');
    exit();
}

$message = '';
$error = '';

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    
    if ($action === 'update_profile') {
        $first_name = trim($_POST['first_name']);
        $last_name = trim($_POST['last_name']);
        $email = trim($_POST['email']);
        $phone = trim($_POST['phone']);
        $address = trim($_POST['address']);
        $city = trim($_POST['city']);
        $country = trim($_POST['country']);
        
        // Validation
        if (empty($first_name) || empty($last_name) || empty($email)) {
            $error = 'First name, last name, and email are required.';
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error = 'Please enter a valid email address.';
        } else {
            // Check if email is already taken by another user
            $existing_user = fetchOne("SELECT user_id FROM users WHERE email = ? AND user_id != ?", [$email, $admin_id]);
            if ($existing_user) {
                $error = 'This email address is already registered.';
            } else {
                // Update profile
                $sql = "UPDATE users SET first_name = ?, last_name = ?, email = ?, phone = ?, address = ?, city = ?, country = ? WHERE user_id = ?";
                $result = executeQuery($sql, [$first_name, $last_name, $email, $phone, $address, $city, $country, $admin_id]);
                
                if ($result) {
                    $message = 'Profile updated successfully!';
                    // Update session data
                    $_SESSION['first_name'] = $first_name;
                    $_SESSION['last_name'] = $last_name;
                    $_SESSION['email'] = $email;
                    // Refresh admin data
                    $admin = fetchOne("SELECT * FROM users WHERE user_id = ? AND user_type = 'admin'", [$admin_id]);
                } else {
                    $error = 'Failed to update profile. Please try again.';
                }
            }
        }
    } elseif ($action === 'change_password') {
        $current_password = $_POST['current_password'];
        $new_password = $_POST['new_password'];
        $confirm_password = $_POST['confirm_password'];
        
        // Validation
        if (empty($current_password) || empty($new_password) || empty($confirm_password)) {
            $error = 'All password fields are required.';
        } elseif ($new_password !== $confirm_password) {
            $error = 'New passwords do not match.';
        } elseif (strlen($new_password) < 6) {
            $error = 'New password must be at least 6 characters long.';
        } else {
            // Verify current password
            if (password_verify($current_password, $admin['password_hash'])) {
                // Update password
                $new_password_hash = password_hash($new_password, PASSWORD_DEFAULT);
                $sql = "UPDATE users SET password_hash = ? WHERE user_id = ?";
                $result = executeQuery($sql, [$new_password_hash, $admin_id]);
                
                if ($result) {
                    $message = 'Password changed successfully!';
                } else {
                    $error = 'Failed to change password. Please try again.';
                }
            } else {
                $error = 'Current password is incorrect.';
            }
        }
    }
}

// Set page variables for header
$page_title = 'Executive Profile';
$page_subtitle = 'Manage your account settings and preferences';

// Define admin page for header
define('ADMIN_PAGE', true);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo $page_title; ?> - <?php echo SITE_NAME; ?></title>
    <meta name="description" content="Executive profile management for luxury hotel administration">

    <!-- Preload critical resources -->
    <link rel="preload" href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&family=Playfair+Display:wght@400;500;600;700&display=swap" as="style">

    <!-- Bootstrap CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- Font Awesome -->
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <!-- Google Fonts -->
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&family=Playfair+Display:wght@400;500;600;700&display=swap" rel="stylesheet">
    <!-- AOS Animation Library -->
    <link href="https://unpkg.com/aos@2.3.1/dist/aos.css" rel="stylesheet">
    <!-- Custom CSS -->
    <link href="../assets/css/style.css" rel="stylesheet">

    <!-- Favicon -->
    <link rel="icon" type="image/x-icon" href="../assets/images/favicon.ico">
</head>
<body class="executive-dashboard">
    <?php include 'includes/admin_header.php'; ?>

    <!-- Executive Main Content -->
    <div class="executive-main">
        <div class="main-content">
            <!-- Alert Messages -->
            <?php if ($message): ?>
                <div class="alert alert-success alert-dismissible fade show" role="alert" data-aos="fade-down">
                    <i class="fas fa-check-circle me-2"></i><?php echo htmlspecialchars($message); ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php endif; ?>

            <?php if ($error): ?>
                <div class="alert alert-danger alert-dismissible fade show" role="alert" data-aos="fade-down">
                    <i class="fas fa-exclamation-circle me-2"></i><?php echo htmlspecialchars($error); ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php endif; ?>

            <div class="container-fluid">
                <div class="row">
                    <!-- Profile Overview Card -->
                    <div class="col-lg-4 mb-4">
                        <div class="kpi-card" data-aos="fade-up">
                            <div class="kpi-header">
                                <div class="kpi-icon-container">
                                    <div class="kpi-icon">
                                        <i class="fas fa-user-tie"></i>
                                    </div>
                                </div>
                                <div class="kpi-badge">
                                    <span class="badge-text">Executive</span>
                                </div>
                            </div>
                            <div class="kpi-content">
                                <div class="kpi-main-value">
                                    <h3><?php echo htmlspecialchars($admin['first_name'] . ' ' . $admin['last_name']); ?></h3>
                                    <p class="text-muted"><?php echo htmlspecialchars($admin['email']); ?></p>
                                </div>
                                <div class="kpi-sub-metrics">
                                    <div class="sub-metric">
                                        <span class="sub-value"><?php echo $admin['user_id']; ?></span>
                                        <span class="sub-label">User ID</span>
                                    </div>
                                    <div class="sub-metric">
                                        <span class="sub-value"><?php echo ucfirst($admin['user_type']); ?></span>
                                        <span class="sub-label">Role</span>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Account Information Card -->
                        <div class="kpi-card" data-aos="fade-up" data-aos-delay="100">
                            <div class="kpi-header">
                                <div class="kpi-icon-container">
                                    <div class="kpi-icon">
                                        <i class="fas fa-info-circle"></i>
                                    </div>
                                </div>
                                <h4>Account Information</h4>
                            </div>
                            <div class="kpi-content">
                                <div class="metric-row">
                                    <span class="metric-label">Member Since</span>
                                    <span class="metric-value"><?php echo date('M d, Y', strtotime($admin['date_created'])); ?></span>
                                </div>
                                <div class="metric-row">
                                    <span class="metric-label">Last Login</span>
                                    <span class="metric-value"><?php echo $admin['last_login'] ? date('M d, Y H:i', strtotime($admin['last_login'])) : 'Never'; ?></span>
                                </div>
                                <div class="metric-row">
                                    <span class="metric-label">Status</span>
                                    <span class="metric-value <?php echo $admin['is_active'] ? 'satisfaction' : 'cancelled'; ?>">
                                        <?php echo $admin['is_active'] ? 'Active' : 'Inactive'; ?>
                                    </span>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Profile Management -->
                    <div class="col-lg-8">
                        <div class="kpi-card" data-aos="fade-up" data-aos-delay="200">
                            <div class="kpi-header">
                                <div class="kpi-icon-container">
                                    <div class="kpi-icon">
                                        <i class="fas fa-edit"></i>
                                    </div>
                                </div>
                                <h4>Profile Information</h4>
                            </div>
                            <div class="kpi-content">
                                <form method="POST" action="">
                                    <input type="hidden" name="action" value="update_profile">
                                    
                                    <div class="row">
                                        <div class="col-md-6 mb-3">
                                            <label for="first_name" class="form-label">First Name *</label>
                                            <input type="text" class="form-control" id="first_name" name="first_name" 
                                                   value="<?php echo htmlspecialchars($admin['first_name']); ?>" required>
                                        </div>
                                        <div class="col-md-6 mb-3">
                                            <label for="last_name" class="form-label">Last Name *</label>
                                            <input type="text" class="form-control" id="last_name" name="last_name" 
                                                   value="<?php echo htmlspecialchars($admin['last_name']); ?>" required>
                                        </div>
                                    </div>
                                    <div class="mb-3">
                                        <label for="email" class="form-label">Email Address *</label>
                                        <input type="email" class="form-control" id="email" name="email" 
                                               value="<?php echo htmlspecialchars($admin['email']); ?>" required>
                                    </div>
                                    <div class="mb-3">
                                        <label for="phone" class="form-label">Phone Number</label>
                                        <input type="tel" class="form-control" id="phone" name="phone" 
                                               value="<?php echo htmlspecialchars($admin['phone'] ?? ''); ?>">
                                    </div>
                                    <div class="mb-3">
                                        <label for="address" class="form-label">Address</label>
                                        <textarea class="form-control" id="address" name="address" rows="3"><?php echo htmlspecialchars($admin['address'] ?? ''); ?></textarea>
                                    </div>
                                    <div class="row">
                                        <div class="col-md-6 mb-3">
                                            <label for="city" class="form-label">City</label>
                                            <input type="text" class="form-control" id="city" name="city" 
                                                   value="<?php echo htmlspecialchars($admin['city'] ?? ''); ?>">
                                        </div>
                                        <div class="col-md-6 mb-3">
                                            <label for="country" class="form-label">Country</label>
                                            <input type="text" class="form-control" id="country" name="country" 
                                                   value="<?php echo htmlspecialchars($admin['country'] ?? 'Ghana'); ?>">
                                        </div>
                                    </div>
                                    
                                    <div class="d-grid">
                                        <button type="submit" class="executive-btn primary">
                                            <i class="fas fa-save me-2"></i>Update Profile
                                        </button>
                                    </div>
                                </form>
                            </div>
                        </div>

                        <!-- Change Password Card -->
                        <div class="kpi-card" data-aos="fade-up" data-aos-delay="300">
                            <div class="kpi-header">
                                <div class="kpi-icon-container">
                                    <div class="kpi-icon">
                                        <i class="fas fa-lock"></i>
                                    </div>
                                </div>
                                <h4>Change Password</h4>
                            </div>
                            <div class="kpi-content">
                                <form method="POST" action="">
                                    <input type="hidden" name="action" value="change_password">
                                    
                                    <div class="mb-3">
                                        <label for="current_password" class="form-label">Current Password *</label>
                                        <input type="password" class="form-control" id="current_password" name="current_password" required>
                                    </div>
                                    <div class="mb-3">
                                        <label for="new_password" class="form-label">New Password *</label>
                                        <input type="password" class="form-control" id="new_password" name="new_password" required>
                                        <div class="form-text">Password must be at least 6 characters long.</div>
                                    </div>
                                    <div class="mb-3">
                                        <label for="confirm_password" class="form-label">Confirm New Password *</label>
                                        <input type="password" class="form-control" id="confirm_password" name="confirm_password" required>
                                    </div>
                                    
                                    <div class="d-grid">
                                        <button type="submit" class="executive-btn secondary">
                                            <i class="fas fa-key me-2"></i>Change Password
                                        </button>
                                    </div>
                                </form>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <?php include 'includes/admin_footer.php'; ?>
</body>
</html>
