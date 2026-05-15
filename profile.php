<?php
session_start();
require_once 'config/config.php';

if (!isLoggedIn()) {
    header('Location: auth/login.php');
    exit();
}

$user_id = $_SESSION['user_id'];
$success = '';
$error = '';

$user = fetchOne("SELECT * FROM users WHERE user_id = ?", [$user_id]);

if (!$user) {
    header('Location: auth/login.php');
    exit();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !isset($_POST['change_password'])) {
    $first_name = isset($_POST['first_name']) ? trim($_POST['first_name']) : '';
    $last_name = isset($_POST['last_name']) ? trim($_POST['last_name']) : '';
    $email = isset($_POST['email']) ? trim($_POST['email']) : '';
    $phone = isset($_POST['phone']) ? trim($_POST['phone']) : '';
    $address = isset($_POST['address']) ? trim($_POST['address']) : '';
    $city = isset($_POST['city']) ? trim($_POST['city']) : '';
    
    if (empty($first_name) || empty($last_name) || empty($email)) {
        $error = 'First name, last name, and email are required.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Please enter a valid email address.';
    } else {
        $existing_user = fetchOne("SELECT user_id FROM users WHERE email = ? AND user_id != ?", [$email, $user_id]);
        
        if ($existing_user) {
            $error = 'This email address is already registered to another account.';
        } else {
            $update_sql = "UPDATE users SET 
                          first_name = ?, 
                          last_name = ?, 
                          email = ?, 
                          phone = ?, 
                          address = ?, 
                          city = ?
                          WHERE user_id = ?";
            
            if (executeQuery($update_sql, [$first_name, $last_name, $email, $phone, $address, $city, $user_id])) {
                $success = 'Your profile has been updated successfully!';
                $_SESSION['first_name'] = $first_name;
                $_SESSION['last_name'] = $last_name;
                $_SESSION['email'] = $email;
                $user = fetchOne("SELECT * FROM users WHERE user_id = ?", [$user_id]);
            } else {
                $error = 'Failed to update profile. Please try again.';
            }
        }
    }
}

if (isset($_POST['change_password'])) {
    $current_password = $_POST['current_password'];
    $new_password = $_POST['new_password'];
    $confirm_password = $_POST['confirm_password'];
    
    if (empty($current_password) || empty($new_password) || empty($confirm_password)) {
        $error = 'All password fields are required.';
    } elseif (strlen($new_password) < 6) {
        $error = 'New password must be at least 6 characters long.';
    } elseif ($new_password !== $confirm_password) {
        $error = 'New passwords do not match.';
    } elseif (!password_verify($current_password, $user['password_hash'])) {
        $error = 'Current password is incorrect.';
    } else {
        $hashed_password = password_hash($new_password, PASSWORD_DEFAULT);
        
        if (executeQuery("UPDATE users SET password_hash = ? WHERE user_id = ?", [$hashed_password, $user_id])) {
            $success = 'Your password has been changed successfully!';
        } else {
            $error = 'Failed to change password. Please try again.';
        }
    }
}

$recent_bookings = fetchAll("
    SELECT b.*, rc.category_name, r.room_number
    FROM bookings b
    JOIN rooms r ON b.room_id = r.room_id
    JOIN room_categories rc ON r.category_id = rc.category_id
    WHERE b.user_id = ?
    ORDER BY b.booking_date DESC
    LIMIT 5
", [$user_id]);

if (!is_array($recent_bookings)) {
    $recent_bookings = [];
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Profile - <?php echo SITE_NAME; ?> | Luxury Hotel Experience</title>
    
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:ital,wght@0,300;0,400;0,500;0,600;0,700;1,300;1,400&family=Montserrat:wght@300;400;500;600;700&family=Lora:ital,wght@0,400;0,500;0,600;1,400;1,500&display=swap" rel="stylesheet">
    
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <link href="https://unpkg.com/aos@2.3.1/dist/aos.css" rel="stylesheet">
    <link href="assets/css/style.css" rel="stylesheet">
    
    <style>
        :root {
            --luxury-gold: #D4AF37;
            --luxury-gold-light: #F4E4BC;
            --luxury-gold-dark: #B8941F;
            --luxury-black: #0A0A0A;
            --luxury-charcoal: #1A1A1A;
            --luxury-white: #FFFFFF;
            --luxury-cream: #FAF9F6;
            --luxury-pearl: #F8F6F0;
            --accent-emerald: #50C878;
            --accent-ruby: #E0115F;
        }

        body {
            font-family: 'Montserrat', 'Helvetica Neue', Arial, sans-serif;
            background: linear-gradient(180deg, var(--luxury-pearl) 0%, var(--luxury-white) 100%);
            color: var(--luxury-charcoal);
            min-height: 100vh;
            padding-top: 80px;
        }

        .profile-container {
            max-width: 1400px;
            margin: 0 auto;
            padding: 3rem 2rem;
        }

        .profile-header {
            background: linear-gradient(135deg, var(--luxury-black) 0%, var(--luxury-charcoal) 100%);
            border-radius: 28px;
            padding: 4rem;
            margin-bottom: 3rem;
            position: relative;
            overflow: hidden;
            box-shadow: 0 20px 60px rgba(0, 0, 0, 0.15);
        }

        .profile-header::before {
            content: '';
            position: absolute;
            top: 0;
            right: 0;
            width: 50%;
            height: 100%;
            background: radial-gradient(circle at 80% 50%, rgba(212, 175, 55, 0.15) 0%, transparent 60%);
            pointer-events: none;
        }

        .header-content {
            display: flex;
            align-items: center;
            gap: 3rem;
            position: relative;
            z-index: 1;
        }

        .avatar-container {
            flex-shrink: 0;
        }

        .avatar-circle {
            width: 140px;
            height: 140px;
            border-radius: 50%;
            background: linear-gradient(135deg, var(--luxury-gold) 0%, var(--luxury-gold-dark) 100%);
            display: flex;
            align-items: center;
            justify-content: center;
            border: 4px solid rgba(255, 255, 255, 0.2);
            box-shadow: 0 10px 30px rgba(212, 175, 55, 0.3);
            transition: transform 0.4s ease, box-shadow 0.4s ease;
        }

        .avatar-circle:hover {
            transform: scale(1.05);
            box-shadow: 0 15px 40px rgba(212, 175, 55, 0.4);
        }

        .avatar-circle i {
            font-size: 3.5rem;
            color: var(--luxury-white);
        }

        .user-info {
            flex: 1;
        }

        .user-name {
            font-family: 'Cormorant Garamond', 'Playfair Display', 'Times New Roman', serif;
            font-size: 3rem;
            font-weight: 600;
            color: var(--luxury-white);
            margin-bottom: 0.75rem;
            letter-spacing: -0.5px;
        }

        .user-badge {
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            background: rgba(212, 175, 55, 0.15);
            padding: 0.5rem 1.25rem;
            border-radius: 50px;
            color: var(--luxury-gold);
            font-size: 0.95rem;
            font-weight: 500;
            margin-bottom: 1.5rem;
            border: 1px solid rgba(212, 175, 55, 0.3);
        }

        .user-meta {
            display: flex;
            gap: 2.5rem;
            flex-wrap: wrap;
        }

        .meta-item {
            display: flex;
            align-items: center;
            gap: 0.75rem;
            color: rgba(255, 255, 255, 0.8);
            font-size: 0.95rem;
        }

        .meta-item i {
            color: var(--luxury-gold);
            font-size: 1.1rem;
        }

        .content-grid {
            display: grid;
            grid-template-columns: 1fr 420px;
            gap: 2.5rem;
        }

        .card {
            background: var(--luxury-white);
            border-radius: 24px;
            padding: 2.5rem;
            box-shadow: 0 4px 24px rgba(0, 0, 0, 0.06);
            border: 1px solid var(--luxury-gold-light);
            margin-bottom: 2rem;
            transition: transform 0.3s ease, box-shadow 0.3s ease;
        }

        .card:hover {
            transform: translateY(-2px);
            box-shadow: 0 8px 32px rgba(0, 0, 0, 0.1);
        }

        .card-header {
            display: flex;
            align-items: center;
            gap: 1.25rem;
            margin-bottom: 2.5rem;
            padding-bottom: 1.5rem;
            border-bottom: 2px solid var(--luxury-gold-light);
        }

        .card-icon {
            width: 56px;
            height: 56px;
            border-radius: 16px;
            background: linear-gradient(135deg, var(--luxury-gold) 0%, var(--luxury-gold-dark) 100%);
            display: flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
            box-shadow: 0 6px 20px rgba(212, 175, 55, 0.35);
        }

        .card-icon i {
            font-size: 1.5rem;
            color: var(--luxury-white);
        }

        .card-title-block {
            flex: 1;
        }

        .card-title {
            font-family: 'Cormorant Garamond', 'Playfair Display', 'Times New Roman', serif;
            font-size: 1.875rem;
            font-weight: 600;
            color: var(--luxury-black);
            margin-bottom: 0.25rem;
        }

        .card-subtitle {
            font-family: 'Lora', 'Georgia', serif;
            font-style: italic;
            color: var(--luxury-charcoal);
            font-size: 1rem;
            opacity: 0.8;
        }

        .form-section {
            background: var(--luxury-pearl);
            border-radius: 18px;
            padding: 2rem;
            margin-bottom: 2rem;
            border: 1px solid rgba(212, 175, 55, 0.15);
        }

        .form-section:last-child {
            margin-bottom: 0;
        }

        .section-header {
            display: flex;
            align-items: center;
            gap: 0.75rem;
            margin-bottom: 1.75rem;
        }

        .section-header i {
            color: var(--luxury-gold);
            font-size: 1.1rem;
        }

        .section-header h4 {
            font-family: 'Montserrat', 'Helvetica Neue', Arial, sans-serif;
            font-size: 1.125rem;
            font-weight: 600;
            color: var(--luxury-black);
            text-transform: uppercase;
            letter-spacing: 1px;
            margin: 0;
        }

        .form-section .form-grid {
            display: grid !important;
            grid-template-columns: repeat(2, 1fr) !important;
            gap: 1.75rem !important;
        }

        @media (max-width: 767.98px) {
            .form-section .form-grid {
                grid-template-columns: 1fr !important;
            }
        }

        .form-group {
            display: flex;
            flex-direction: column;
            gap: 0.625rem;
        }

        .form-button-group {
            margin-top: 1.5rem;
        }

        .form-group.full-width {
            grid-column: 1 / -1;
        }

        .form-label {
            display: flex;
            align-items: center;
            gap: 0.5rem;
            font-family: 'Montserrat', 'Helvetica Neue', Arial, sans-serif;
            font-size: 0.925rem;
            font-weight: 500;
            color: var(--luxury-black);
        }

        .form-label i {
            color: var(--luxury-gold);
            font-size: 0.95rem;
        }

        .form-input {
            width: 100%;
            padding: 1rem 1.25rem;
            border: 2px solid var(--luxury-gold-light);
            border-radius: 14px;
            font-family: 'Lora', 'Georgia', serif;
            font-size: 1rem;
            color: var(--luxury-black);
            background: var(--luxury-white);
            transition: all 0.3s ease;
        }

        .form-input:focus {
            outline: none;
            border-color: var(--luxury-gold);
            background: var(--luxury-pearl);
            box-shadow: 0 0 0 4px rgba(212, 175, 55, 0.1);
        }

        .form-input::placeholder {
            color: rgba(26, 26, 26, 0.4);
        }

        textarea.form-input {
            resize: vertical;
            min-height: 100px;
        }

        .btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 0.75rem;
            padding: 1rem 2.5rem;
            border-radius: 14px;
            font-family: 'Montserrat', 'Helvetica Neue', Arial, sans-serif;
            font-size: 1rem;
            font-weight: 600;
            border: none;
            cursor: pointer;
            transition: all 0.3s ease;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .btn-primary {
            background: linear-gradient(135deg, var(--luxury-gold) 0%, var(--luxury-gold-dark) 100%);
            color: var(--luxury-white);
            box-shadow: 0 6px 20px rgba(212, 175, 55, 0.35);
        }

        .btn-primary:hover {
            transform: translateY(-2px);
            box-shadow: 0 10px 30px rgba(212, 175, 55, 0.5);
        }

        .btn-secondary {
            background: linear-gradient(135deg, var(--luxury-black) 0%, var(--luxury-charcoal) 100%);
            color: var(--luxury-gold);
            box-shadow: 0 6px 20px rgba(0, 0, 0, 0.2);
        }

        .btn-secondary:hover {
            transform: translateY(-2px);
            box-shadow: 0 10px 30px rgba(0, 0, 0, 0.3);
        }

        .alert {
            display: flex;
            align-items: flex-start;
            gap: 1rem;
            padding: 1.25rem 1.5rem;
            border-radius: 14px;
            margin-bottom: 2rem;
            border-left: 4px solid;
        }

        .alert-success {
            background: rgba(80, 200, 120, 0.08);
            border-color: var(--accent-emerald);
            color: var(--accent-emerald);
        }

        .alert-error {
            background: rgba(224, 17, 95, 0.08);
            border-color: var(--accent-ruby);
            color: var(--accent-ruby);
        }

        .alert-icon {
            font-size: 1.25rem;
            flex-shrink: 0;
        }

        .alert-message {
            flex: 1;
            font-size: 0.95rem;
        }

        .help-text {
            font-size: 0.875rem;
            color: rgba(26, 26, 26, 0.6);
            font-style: italic;
            margin-top: 0.5rem;
        }

        .booking-item {
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 1.25rem;
            background: var(--luxury-pearl);
            border-radius: 14px;
            margin-bottom: 1rem;
            border: 1px solid rgba(212, 175, 55, 0.15);
            transition: all 0.3s ease;
        }

        .booking-item:hover {
            transform: translateX(4px);
            background: rgba(212, 175, 55, 0.05);
        }

        .booking-info h6 {
            font-family: 'Montserrat', 'Helvetica Neue', Arial, sans-serif;
            font-size: 1rem;
            font-weight: 600;
            color: var(--luxury-gold);
            margin: 0 0 0.25rem 0;
        }

        .booking-details {
            font-size: 0.875rem;
            color: var(--luxury-charcoal);
            opacity: 0.8;
            margin: 0;
        }

        .booking-status {
            padding: 0.35rem 0.85rem;
            border-radius: 50px;
            font-size: 0.75rem;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .booking-status.confirmed {
            background: rgba(80, 200, 120, 0.15);
            color: var(--accent-emerald);
        }

        .booking-status.pending {
            background: rgba(255, 191, 0, 0.15);
            color: #FFBF00;
        }

        .booking-status.cancelled {
            background: rgba(224, 17, 95, 0.15);
            color: var(--accent-ruby);
        }

        .booking-status.completed {
            background: rgba(15, 82, 186, 0.15);
            color: #0F52BA;
        }

        .empty-state {
            text-align: center;
            padding: 3rem 2rem;
        }

        .empty-icon {
            width: 80px;
            height: 80px;
            border-radius: 50%;
            background: linear-gradient(135deg, var(--luxury-gold) 0%, var(--luxury-gold-light) 100%);
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto 1.5rem;
        }

        .empty-icon i {
            font-size: 2rem;
            color: var(--luxury-white);
        }

        .empty-title {
            font-family: 'Cormorant Garamond', 'Playfair Display', 'Times New Roman', serif;
            font-size: 1.5rem;
            font-weight: 600;
            color: var(--luxury-black);
            margin-bottom: 0.5rem;
        }

        .empty-text {
            font-size: 0.95rem;
            color: var(--luxury-charcoal);
            opacity: 0.8;
            margin-bottom: 1.5rem;
        }

        .link {
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            color: var(--luxury-gold);
            font-weight: 600;
            text-decoration: none;
            transition: all 0.3s ease;
        }

        .link:hover {
            color: var(--luxury-gold-dark);
            gap: 0.75rem;
        }

        @media (max-width: 1200px) {
            .content-grid {
                grid-template-columns: 1fr 360px;
            }
        }

        @media (max-width: 991.98px) {
            .content-grid {
                grid-template-columns: 1fr;
            }

            .profile-header {
                padding: 2.5rem 2rem;
            }

            .header-content {
                flex-direction: column;
                text-align: center;
            }

            .user-meta {
                justify-content: center;
            }
        }

        @media (max-width: 767.98px) {
            .profile-container {
                padding: 2rem 1.25rem;
            }

            .user-name {
                font-size: 2.25rem;
            }

            .card {
                padding: 1.75rem;
            }

            .form-grid {
                grid-template-columns: 1fr;
            }

            .btn {
                width: 100%;
            }
        }
    </style>
</head>
<body>
    <?php include 'includes/user_header.php'; ?>

    <div class="profile-container">
        <?php if ($error): ?>
            <div class="alert alert-error" data-aos="shake">
                <div class="alert-icon">
                    <i class="fas fa-exclamation-triangle"></i>
                </div>
                <div class="alert-message"><?php echo $error; ?></div>
            </div>
        <?php endif; ?>

        <?php if ($success): ?>
            <div class="alert alert-success" data-aos="fade-in">
                <div class="alert-icon">
                    <i class="fas fa-check-circle"></i>
                </div>
                <div class="alert-message"><?php echo $success; ?></div>
            </div>
        <?php endif; ?>

        <div class="profile-header" data-aos="fade-down">
            <div class="header-content">
                <div class="avatar-container">
                    <div class="avatar-circle">
                        <i class="fas fa-user"></i>
                    </div>
                </div>
                <div class="user-info">
                    <h1 class="user-name"><?php echo htmlspecialchars($user['first_name'] . ' ' . $user['last_name']); ?></h1>
                    <div class="user-badge">
                        <i class="fas fa-crown"></i>
                        Valued Guest Member
                    </div>
                    <div class="user-meta">
                        <div class="meta-item">
                                <i class="fas fa-calendar-alt"></i>
                                Member since <?php 
                                    if (!empty($user['date_created'])) {
                                        echo date('F Y', strtotime($user['date_created'])); 
                                    } else {
                                        echo 'Unknown';
                                    }
                                ?>
                        </div>
                        <div class="meta-item">
                            <i class="fas fa-hotel"></i>
                            <?php echo count($recent_bookings); ?> Recent Bookings
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="content-grid">
            <div class="main-column">
                <div class="card" data-aos="fade-up" data-aos-delay="100">
                    <div class="card-header">
                        <div class="card-icon">
                            <i class="fas fa-user-edit"></i>
                        </div>
                        <div class="card-title-block">
                            <h3 class="card-title">Personal Information</h3>
                            <p class="card-subtitle">Manage your account details and preferences</p>
                        </div>
                    </div>

                    <form method="POST" action="">
                        <div class="form-section">
                            <div class="section-header">
                                <i class="fas fa-user"></i>
                                <h4>Personal Details</h4>
                            </div>
                            <div class="form-grid">
                                <div class="form-group">
                                    <label class="form-label">
                                        <i class="fas fa-user"></i>
                                        First Name *
                                    </label>
                                    <input type="text"
                                           class="form-input"
                                           name="first_name"
                                           value="<?php echo htmlspecialchars($user['first_name']); ?>"
                                           required>
                                </div>
                                <div class="form-group">
                                    <label class="form-label">
                                        <i class="fas fa-user"></i>
                                        Last Name *
                                    </label>
                                    <input type="text"
                                           class="form-input"
                                           name="last_name"
                                           value="<?php echo htmlspecialchars($user['last_name']); ?>"
                                           required>
                                </div>
                            </div>
                        </div>

                        <div class="form-section">
                            <div class="section-header">
                                <i class="fas fa-address-book"></i>
                                <h4>Contact Information</h4>
                            </div>
                            <div class="form-grid">
                                <div class="form-group full-width">
                                    <label class="form-label">
                                        <i class="fas fa-envelope"></i>
                                        Email Address *
                                    </label>
                                    <input type="email"
                                           class="form-input"
                                           name="email"
                                           value="<?php echo htmlspecialchars($user['email']); ?>"
                                           required>
                                </div>
                                <div class="form-group full-width">
                                    <label class="form-label">
                                        <i class="fas fa-phone"></i>
                                        Phone Number
                                    </label>
                                    <input type="tel"
                                           class="form-input"
                                           name="phone"
                                           value="<?php echo htmlspecialchars($user['phone']); ?>"
                                           placeholder="+233 XXX XXX XXX">
                                </div>
                            </div>
                        </div>

                        <div class="form-section">
                            <div class="section-header">
                                <i class="fas fa-map-marker-alt"></i>
                                <h4>Address Information</h4>
                            </div>
                            <div class="form-grid">
                                <div class="form-group full-width">
                                    <label class="form-label">
                                        <i class="fas fa-home"></i>
                                        Address
                                    </label>
                                    <textarea class="form-input"
                                              name="address"
                                              rows="2"
                                              placeholder="Enter your address"><?php echo htmlspecialchars($user['address']); ?></textarea>
                                </div>
                                <div class="form-group">
                                    <label class="form-label">
                                        <i class="fas fa-city"></i>
                                        City
                                    </label>
                                    <input type="text"
                                           class="form-input"
                                           name="city"
                                           value="<?php echo htmlspecialchars($user['city']); ?>"
                                           placeholder="Enter your city">
                                </div>
                            </div>
                        </div>

                        <div class="form-button-group">
                            <button type="submit" class="btn btn-primary">
                                <span>Update Profile</span>
                                <i class="fas fa-save"></i>
                            </button>
                        </div>
                    </form>
                </div>
            </div>

            <div class="sidebar-column">
                <div class="card" data-aos="fade-up" data-aos-delay="300">
                    <div class="card-header">
                        <div class="card-icon">
                            <i class="fas fa-shield-alt"></i>
                        </div>
                        <div class="card-title-block">
                            <h3 class="card-title">Security</h3>
                            <p class="card-subtitle">Change your password</p>
                        </div>
                    </div>

                    <form method="POST" action="">
                        <input type="hidden" name="change_password" value="1">

                        <div class="form-group">
                            <label class="form-label">
                                <i class="fas fa-lock"></i>
                                Current Password
                            </label>
                            <input type="password"
                                   class="form-input"
                                   name="current_password"
                                   required>
                        </div>

                        <div class="form-group">
                            <label class="form-label">
                                <i class="fas fa-key"></i>
                                New Password
                            </label>
                            <input type="password"
                                   class="form-input"
                                   name="new_password"
                                   required>
                            <p class="help-text">
                                <i class="fas fa-info-circle"></i>
                                Minimum 6 characters required
                            </p>
                        </div>

                        <div class="form-group">
                            <label class="form-label">
                                <i class="fas fa-check-circle"></i>
                                Confirm Password
                            </label>
                            <input type="password"
                                   class="form-input"
                                   name="confirm_password"
                                   required>
                        </div>

                        <div class="form-button-group">
                            <button type="submit" class="btn btn-secondary">
                                <span>Change Password</span>
                                <i class="fas fa-shield-alt"></i>
                            </button>
                        </div>
                    </form>
                </div>

                <div class="card" data-aos="fade-up" data-aos-delay="500">
                    <div class="card-header">
                        <div class="card-icon">
                            <i class="fas fa-calendar-check"></i>
                        </div>
                        <div class="card-title-block">
                            <h3 class="card-title">Recent Bookings</h3>
                            <p class="card-subtitle">Your latest reservations</p>
                        </div>
                    </div>

                    <?php if (empty($recent_bookings)): ?>
                        <div class="empty-state">
                            <div class="empty-icon">
                                <i class="fas fa-calendar-times"></i>
                            </div>
                            <h4 class="empty-title">No Bookings Yet</h4>
                            <p class="empty-text">Start planning your luxury stay with us</p>
                            <a href="search.php" class="btn btn-primary">
                                <span>Book Now</span>
                                <i class="fas fa-arrow-right"></i>
                            </a>
                        </div>
                    <?php else: ?>
                        <div class="bookings-list">
                            <?php foreach ($recent_bookings as $booking): ?>
                                <div class="booking-item">
                                    <div class="booking-info">
                                        <h6><?php echo htmlspecialchars($booking['category_name']); ?></h6>
                                        <p class="booking-details">
                                            Room <?php echo htmlspecialchars($booking['room_number']); ?> •
                                            <?php echo date('M j, Y', strtotime($booking['check_in_date'])); ?> -
                                            <?php echo date('M j, Y', strtotime($booking['check_out_date'])); ?>
                                        </p>
                                    </div>
                                    <span class="booking-status <?php echo strtolower($booking['booking_status']); ?>">
                                        <?php echo ucfirst($booking['booking_status']); ?>
                                    </span>
                                </div>
                            <?php endforeach; ?>
                        </div>
                        <div style="margin-top: 1.5rem; padding-top: 1.5rem; border-top: 1px solid var(--luxury-gold-light);">
                            <a href="bookings.php" class="link">
                                <span>View All Bookings</span>
                                <i class="fas fa-arrow-right"></i>
                            </a>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://unpkg.com/aos@2.3.1/dist/aos.js"></script>

    <script>
        AOS.init({
            duration: 800,
            easing: 'ease-out-cubic',
            once: true,
            offset: 50
        });

        const alerts = document.querySelectorAll('.alert');
        alerts.forEach(alert => {
            setTimeout(() => {
                alert.style.opacity = '0';
                alert.style.transform = 'translateY(-20px)';
                setTimeout(() => {
                    alert.remove();
                }, 300);
            }, 5000);
        });

        window.addEventListener('scroll', function() {
            const navbar = document.getElementById('mainNavbar');
            if (window.scrollY > 50) {
                navbar.classList.add('scrolled');
            } else {
                navbar.classList.remove('scrolled');
            }
        });
    </script>
</body>
</html>
