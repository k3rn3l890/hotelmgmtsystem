<?php
session_start();

// Check if user is logged in
if (!isset($_SESSION['user_id'])) {
    header('Location: ../auth/login.php');
    exit;
}

$message = '';
$session_info = [];

// Get current session information
foreach ($_SESSION as $key => $value) {
    if (strpos(strtolower($key), 'password') === false) {
        $session_info[$key] = $value;
    }
}

// Handle session fix
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['fix_session'])) {
    try {
        require_once '../config/database.php';
        $pdo = (new Database())->getConnection();
        
        // Get user information from database
        $stmt = $pdo->prepare("SELECT user_id, username, email, user_type FROM users WHERE user_id = ?");
        $stmt->execute([$_SESSION['user_id']]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($user) {
            // Update session with correct information
            $_SESSION['user_type'] = $user['user_type'];
            $_SESSION['username'] = $user['username'];
            $_SESSION['email'] = $user['email'];
            
            // Also set alternative role keys for compatibility
            $_SESSION['role'] = $user['user_type'];
            $_SESSION['user_role'] = $user['user_type'];
            
            $message = "Session fixed successfully! User type set to: " . $user['user_type'];
            
            // Refresh session info
            $session_info = [];
            foreach ($_SESSION as $key => $value) {
                if (strpos(strtolower($key), 'password') === false) {
                    $session_info[$key] = $value;
                }
            }
        } else {
            $message = "Error: User not found in database.";
        }
    } catch (Exception $e) {
        $message = "Error fixing session: " . $e->getMessage();
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Fix Session - Hotel Admin</title>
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
        
        .session-container {
            max-width: 800px;
            margin: 2rem auto;
            padding: 0 1rem;
        }
        
        .session-card {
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
        
        .session-info {
            background: #f8fafc;
            border-radius: 8px;
            padding: 1rem;
            margin: 1rem 0;
        }
        
        .session-key {
            font-weight: 600;
            color: var(--luxury-charcoal);
        }
        
        .session-value {
            color: #6b7280;
            font-family: monospace;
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
    <div class="session-container">
        <div class="session-card">
            <div class="card-header">
                <h2><i class="fas fa-user-cog me-2"></i>Session Management</h2>
                <p class="mb-0 opacity-75">Fix session authentication issues for room management</p>
            </div>
            
            <div class="p-4">
                <?php if ($message): ?>
                    <div class="alert <?php echo strpos($message, 'Error') === 0 ? 'alert-danger' : 'alert-success'; ?>">
                        <i class="fas <?php echo strpos($message, 'Error') === 0 ? 'fa-exclamation-triangle' : 'fa-check-circle'; ?> me-2"></i>
                        <?php echo htmlspecialchars($message); ?>
                        
                        <?php if (strpos($message, 'successfully') !== false): ?>
                            <div class="mt-3">
                                <a href="rooms.php" class="btn btn-primary me-2">
                                    <i class="fas fa-door-open me-2"></i>Test Room Management
                                </a>
                                <a href="dashboard.php" class="btn btn-secondary">
                                    <i class="fas fa-tachometer-alt me-2"></i>Dashboard
                                </a>
                            </div>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
                
                <div class="session-info">
                    <h5><i class="fas fa-info-circle text-primary"></i> Current Session Information</h5>
                    
                    <?php if (empty($session_info)): ?>
                        <p class="text-muted">No session data available.</p>
                    <?php else: ?>
                        <div class="row">
                            <?php foreach ($session_info as $key => $value): ?>
                                <div class="col-md-6 mb-2">
                                    <span class="session-key"><?php echo htmlspecialchars($key); ?>:</span>
                                    <span class="session-value"><?php echo htmlspecialchars($value); ?></span>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
                
                <?php 
                $current_user_type = $_SESSION['user_type'] ?? 'not_set';
                $needs_fix = $current_user_type !== 'admin';
                ?>
                
                <?php if ($needs_fix): ?>
                    <div class="alert alert-warning">
                        <h5><i class="fas fa-exclamation-triangle"></i> Session Issue Detected</h5>
                        <p>Current user type: <strong><?php echo htmlspecialchars($current_user_type); ?></strong></p>
                        <p>The room management system requires admin access. Click below to fix your session:</p>
                    </div>
                    
                    <form method="POST" class="text-center">
                        <button type="submit" name="fix_session" class="btn btn-fix btn-lg" 
                                onclick="return confirm('This will update your session with the correct user type from the database. Continue?')">
                            <i class="fas fa-magic me-2"></i>Fix Session Authentication
                        </button>
                    </form>
                <?php else: ?>
                    <div class="alert alert-success">
                        <h5><i class="fas fa-check-circle"></i> Session is Valid</h5>
                        <p>Current user type: <strong><?php echo htmlspecialchars($current_user_type); ?></strong></p>
                        <p>Your session has the correct admin access. Room management should work properly.</p>
                        <a href="rooms.php" class="btn btn-primary">
                            <i class="fas fa-door-open me-2"></i>Go to Room Management
                        </a>
                    </div>
                <?php endif; ?>
                
                <div class="mt-4">
                    <h6>Quick Actions:</h6>
                    <div class="d-flex gap-2 flex-wrap">
                        <a href="rooms.php" class="btn btn-outline-primary btn-sm">
                            <i class="fas fa-door-open me-1"></i>Room Management
                        </a>
                        <a href="dashboard.php" class="btn btn-outline-secondary btn-sm">
                            <i class="fas fa-tachometer-alt me-1"></i>Dashboard
                        </a>
                        <button class="btn btn-outline-info btn-sm" onclick="location.reload()">
                            <i class="fas fa-sync me-1"></i>Refresh
                        </button>
                        <a href="../auth/logout.php" class="btn btn-outline-danger btn-sm">
                            <i class="fas fa-sign-out-alt me-1"></i>Logout & Re-login
                        </a>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
