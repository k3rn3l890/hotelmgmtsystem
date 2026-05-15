<?php
require_once '../config/config.php';

$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $first_name = sanitizeInput($_POST['first_name']);
    $last_name = sanitizeInput($_POST['last_name']);
    $email = sanitizeInput($_POST['email']);
    $phone = sanitizeInput($_POST['phone']);
    $password = $_POST['password'];
    $confirm_password = $_POST['confirm_password'];
    
    // Validation
    if (empty($first_name) || empty($last_name) || empty($email) || empty($password)) {
        $error = 'Please fill in all required fields.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Please enter a valid email address.';
    } elseif (strlen($password) < 6) {
        $error = 'Password must be at least 6 characters long.';
    } elseif ($password !== $confirm_password) {
        $error = 'Passwords do not match.';
    } else {
        // Check if email already exists
        $existing_user = fetchOne("SELECT user_id FROM users WHERE email = ?", [$email]);
        
        if ($existing_user) {
            $error = 'An account with this email already exists.';
        } else {
            // Create new user
            $password_hash = password_hash($password, PASSWORD_DEFAULT);
            
            $sql = "INSERT INTO users (first_name, last_name, email, phone, password_hash) 
                    VALUES (?, ?, ?, ?, ?)";
            
            if (executeQuery($sql, [$first_name, $last_name, $email, $phone, $password_hash])) {
                $success = 'Account created successfully! You can now log in.';
                // Clear form data
                $_POST = [];
            } else {
                $error = 'Failed to create account. Please try again.';
            }
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Join Evita - <?php echo SITE_NAME; ?> | Luxury Hotel Experience</title>

    <!-- Luxury Fonts -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:ital,wght@0,300;0,400;0,500;0,600;0,700;1,300;1,400&family=Montserrat:wght@300;400;500;600;700&family=Lora:ital,wght@0,400;0,500;0,600;1,400;1,500&display=swap" rel="stylesheet">

    <!-- Bootstrap CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- Font Awesome -->
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <!-- AOS Animation -->
    <link href="https://unpkg.com/aos@2.3.1/dist/aos.css" rel="stylesheet">
    <!-- Custom CSS -->
    <link href="../assets/css/style.css" rel="stylesheet">

    <style>
        :root {
            --luxury-black: #1a1a1a;
            --luxury-gold: #d4af37;
            --luxury-white: #ffffff;
            --luxury-pearl: #f8f9fa;
            --luxury-charcoal: #2c2c2c;
        }

        body {
            font-family: 'Lora', serif;
            background: linear-gradient(135deg, var(--luxury-black) 0%, var(--luxury-charcoal) 50%, #1a1a1a 100%);
            min-height: 100vh;
            position: relative;
            overflow-x: hidden;
        }

        body::before {
            content: '';
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background-image: url('https://images.unsplash.com/photo-1566073771259-6a8506099945?w=1920&h=1080&fit=crop&crop=center');
            background-size: cover;
            background-position: center;
            background-attachment: fixed;
            opacity: 0.15;
            z-index: -2;
        }

        body::after {
            content: '';
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background:
                radial-gradient(circle at 20% 20%, rgba(212, 175, 55, 0.1) 0%, transparent 50%),
                radial-gradient(circle at 80% 80%, rgba(212, 175, 55, 0.05) 0%, transparent 50%),
                linear-gradient(135deg, rgba(26, 26, 26, 0.9) 0%, rgba(44, 44, 44, 0.8) 100%);
            z-index: -1;
        }
    </style>
</head>
<body>
    <!-- Premium Navigation -->
    <nav class="luxury-auth-nav" data-aos="fade-down">
        <div class="container">
            <div class="nav-content">
                <a class="luxury-brand-auth" href="../index.php">
                    <div class="brand-container-auth">
                        <div class="brand-icon-auth">
                            <i class="fas fa-crown"></i>
                        </div>
                        <div class="brand-text-auth">
                            <span class="brand-name-auth">Evita</span>
                            <span class="brand-tagline-auth">Hotel</span>
                        </div>
                    </div>
                </a>

                <div class="nav-actions-auth">
                    <a href="login.php" class="back-home-btn">
                        <i class="fas fa-sign-in-alt me-2"></i>
                        <span>Sign In</span>
                    </a>
                </div>
            </div>
        </div>
    </nav>

    <!-- Premium Registration Container -->
    <div class="luxury-auth-container">
        <div class="container">
            <div class="row justify-content-center align-items-center min-vh-100">
                <div class="col-lg-6 col-md-8 col-sm-10">
                    <!-- Premium Registration Card -->
                    <div class="luxury-register-card" data-aos="fade-up" data-aos-delay="200">
                        <!-- Card Header -->
                        <div class="luxury-card-header">
                            <div class="header-icon">
                                <i class="fas fa-user-plus"></i>
                            </div>
                            <h1 class="luxury-title">Join Evita Hotel</h1>
                            <p class="luxury-subtitle">Create your exclusive membership account</p>
                        </div>

                        <!-- Alert Messages -->
                        <?php if ($error): ?>
                            <div class="luxury-alert luxury-alert-error" data-aos="shake">
                                <div class="alert-icon">
                                    <i class="fas fa-exclamation-triangle"></i>
                                </div>
                                <div class="alert-content">
                                    <span class="alert-message"><?php echo $error; ?></span>
                                </div>
                            </div>
                        <?php endif; ?>

                        <?php if ($success): ?>
                            <div class="luxury-alert luxury-alert-success" data-aos="fade-in">
                                <div class="alert-icon">
                                    <i class="fas fa-check-circle"></i>
                                </div>
                                <div class="alert-content">
                                    <span class="alert-message"><?php echo $success; ?></span>
                                    <div class="alert-action">
                                        <a href="login.php" class="luxury-success-btn">
                                            <i class="fas fa-sign-in-alt me-2"></i>
                                            Continue to Sign In
                                        </a>
                                    </div>
                                </div>
                            </div>
                        <?php endif; ?>

                        <!-- Premium Registration Form -->
                        <form method="POST" action="" class="luxury-form" data-aos="fade-up" data-aos-delay="400">
                            <!-- Personal Information Section -->
                            <div class="form-section">
                                <h6 class="section-title">
                                    <i class="fas fa-user"></i>
                                    Personal Information
                                </h6>
                                <div class="row">
                                    <div class="col-md-6">
                                        <div class="luxury-form-group">
                                            <label for="first_name" class="luxury-form-label">
                                                <i class="fas fa-user label-icon"></i>
                                                First Name *
                                            </label>
                                            <div class="luxury-input-wrapper">
                                                <input type="text"
                                                       class="luxury-form-input"
                                                       id="first_name"
                                                       name="first_name"
                                                       value="<?php echo isset($_POST['first_name']) ? htmlspecialchars($_POST['first_name']) : ''; ?>"
                                                       placeholder="Enter your first name"
                                                       required>
                                                <div class="input-focus-line"></div>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="col-md-6">
                                        <div class="luxury-form-group">
                                            <label for="last_name" class="luxury-form-label">
                                                <i class="fas fa-user label-icon"></i>
                                                Last Name *
                                            </label>
                                            <div class="luxury-input-wrapper">
                                                <input type="text"
                                                       class="luxury-form-input"
                                                       id="last_name"
                                                       name="last_name"
                                                       value="<?php echo isset($_POST['last_name']) ? htmlspecialchars($_POST['last_name']) : ''; ?>"
                                                       placeholder="Enter your last name"
                                                       required>
                                                <div class="input-focus-line"></div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <!-- Contact Information Section -->
                            <div class="form-section">
                                <h6 class="section-title">
                                    <i class="fas fa-address-book"></i>
                                    Contact Information
                                </h6>
                                <div class="luxury-form-group">
                                    <label for="email" class="luxury-form-label">
                                        <i class="fas fa-envelope label-icon"></i>
                                        Email Address *
                                    </label>
                                    <div class="luxury-input-wrapper">
                                        <input type="email"
                                               class="luxury-form-input"
                                               id="email"
                                               name="email"
                                               value="<?php echo isset($_POST['email']) ? htmlspecialchars($_POST['email']) : ''; ?>"
                                               placeholder="Enter your email address"
                                               required>
                                        <div class="input-focus-line"></div>
                                    </div>
                                </div>

                                <div class="luxury-form-group">
                                    <label for="phone" class="luxury-form-label">
                                        <i class="fas fa-phone label-icon"></i>
                                        Phone Number
                                    </label>
                                    <div class="luxury-input-wrapper">
                                        <input type="tel"
                                               class="luxury-form-input"
                                               id="phone"
                                               name="phone"
                                               value="<?php echo isset($_POST['phone']) ? htmlspecialchars($_POST['phone']) : ''; ?>"
                                               placeholder="+233 XXX XXX XXX">
                                        <div class="input-focus-line"></div>
                                    </div>
                                </div>
                            </div>

                            <!-- Security Section -->
                            <div class="form-section">
                                <h6 class="section-title">
                                    <i class="fas fa-shield-alt"></i>
                                    Account Security
                                </h6>
                                <div class="row">
                                    <div class="col-md-6">
                                        <div class="luxury-form-group">
                                            <label for="password" class="luxury-form-label">
                                                <i class="fas fa-lock label-icon"></i>
                                                Password *
                                            </label>
                                            <div class="luxury-input-wrapper">
                                                <input type="password"
                                                       class="luxury-form-input"
                                                       id="password"
                                                       name="password"
                                                       placeholder="Create a secure password"
                                                       required>
                                                <button type="button" class="luxury-password-toggle" id="togglePassword">
                                                    <i class="fas fa-eye"></i>
                                                </button>
                                                <div class="input-focus-line"></div>
                                            </div>
                                            <div class="luxury-form-help">
                                                <i class="fas fa-info-circle"></i>
                                                Minimum 6 characters required
                                            </div>
                                        </div>
                                    </div>
                                    <div class="col-md-6">
                                        <div class="luxury-form-group">
                                            <label for="confirm_password" class="luxury-form-label">
                                                <i class="fas fa-lock label-icon"></i>
                                                Confirm Password *
                                            </label>
                                            <div class="luxury-input-wrapper">
                                                <input type="password"
                                                       class="luxury-form-input"
                                                       id="confirm_password"
                                                       name="confirm_password"
                                                       placeholder="Confirm your password"
                                                       required>
                                                <div class="input-focus-line"></div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>



                            <!-- Terms and Conditions -->
                            <div class="form-section">
                                <div class="luxury-form-group">
                                    <div class="luxury-checkbox-wrapper">
                                        <input type="checkbox" class="luxury-checkbox" id="terms" required>
                                        <label for="terms" class="luxury-checkbox-label">
                                            <span class="checkbox-custom"></span>
                                            <span class="checkbox-text">
                                                I agree to the
                                                <a href="#" class="luxury-link-inline">Terms of Service</a>
                                                and
                                                <a href="#" class="luxury-link-inline">Privacy Policy</a>
                                            </span>
                                        </label>
                                    </div>
                                </div>
                            </div>

                            <!-- Submit Button -->
                            <div class="luxury-form-group">
                                <button type="submit" class="luxury-submit-btn">
                                    <span class="btn-text">Create Your Account</span>
                                    <i class="fas fa-arrow-right btn-icon"></i>
                                    <div class="btn-shimmer"></div>
                                </button>
                            </div>
                        </form>

                        <!-- Premium Divider -->
                        <div class="luxury-divider" data-aos="fade-in" data-aos-delay="600">
                            <div class="divider-line"></div>
                            <div class="divider-text">or</div>
                            <div class="divider-line"></div>
                        </div>

                        <!-- Premium Links -->
                        <div class="luxury-links" data-aos="fade-up" data-aos-delay="700">
                            <span class="link-text">Already have an account?</span>
                            <a href="login.php" class="luxury-link luxury-link-primary">
                                <i class="fas fa-sign-in-alt me-2"></i>
                                Sign in here
                            </a>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Scripts -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://unpkg.com/aos@2.3.1/dist/aos.js"></script>

    <script>
        // Initialize AOS
        AOS.init({
            duration: 800,
            easing: 'ease-out-cubic',
            once: true,
            offset: 50
        });

        // Premium password toggle
        document.getElementById('togglePassword').addEventListener('click', function() {
            const password = document.getElementById('password');
            const icon = this.querySelector('i');

            if (password.type === 'password') {
                password.type = 'text';
                icon.classList.remove('fa-eye');
                icon.classList.add('fa-eye-slash');
                this.setAttribute('aria-label', 'Hide password');
            } else {
                password.type = 'password';
                icon.classList.remove('fa-eye-slash');
                icon.classList.add('fa-eye');
                this.setAttribute('aria-label', 'Show password');
            }
        });

        // Enhanced password confirmation validation
        document.getElementById('confirm_password').addEventListener('input', function() {
            const password = document.getElementById('password').value;
            const confirmPassword = this.value;

            if (password !== confirmPassword) {
                this.setCustomValidity('Passwords do not match');
                this.parentElement.classList.add('error');
            } else {
                this.setCustomValidity('');
                this.parentElement.classList.remove('error');
            }
        });

        // Form validation and enhancement
        const form = document.querySelector('.luxury-form');
        const inputs = document.querySelectorAll('.luxury-form-input, .luxury-form-textarea');

        inputs.forEach(input => {
            // Add focus effects
            input.addEventListener('focus', function() {
                this.parentElement.classList.add('focused');
            });

            input.addEventListener('blur', function() {
                if (!this.value) {
                    this.parentElement.classList.remove('focused');
                }
            });

            // Check if input has value on load
            if (input.value) {
                input.parentElement.classList.add('focused');
            }
        });

        // Submit button animation
        const submitBtn = document.querySelector('.luxury-submit-btn');
        form.addEventListener('submit', function() {
            submitBtn.classList.add('loading');
            submitBtn.querySelector('.btn-text').textContent = 'Creating your account...';
        });

        // Real-time password strength indicator
        document.getElementById('password').addEventListener('input', function() {
            const password = this.value;
            const helpText = this.parentElement.parentElement.querySelector('.luxury-form-help');

            if (password.length === 0) {
                helpText.innerHTML = '<i class="fas fa-info-circle"></i> Minimum 6 characters required';
                helpText.className = 'luxury-form-help';
            } else if (password.length < 6) {
                helpText.innerHTML = '<i class="fas fa-exclamation-triangle"></i> Password too short';
                helpText.className = 'luxury-form-help error';
            } else if (password.length >= 6 && password.length < 8) {
                helpText.innerHTML = '<i class="fas fa-check-circle"></i> Good password strength';
                helpText.className = 'luxury-form-help success';
            } else {
                helpText.innerHTML = '<i class="fas fa-shield-alt"></i> Strong password';
                helpText.className = 'luxury-form-help success';
            }
        });
    </script>
</body>
</html>
