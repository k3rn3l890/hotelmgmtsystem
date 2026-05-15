<?php
require_once '../config/config.php';

$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $email = sanitizeInput($_POST['email']);
    $password = $_POST['password'];
    
    if (empty($email) || empty($password)) {
        $error = 'Please fill in all fields.';
    } else {
        // Check user credentials
        $user = fetchOne("SELECT * FROM users WHERE email = ? AND is_active = 1", [$email]);
        
        if ($user && password_verify($password, $user['password_hash'])) {
            // Set session variables
            $_SESSION['user_id'] = $user['user_id'];
            $_SESSION['first_name'] = $user['first_name'];
            $_SESSION['last_name'] = $user['last_name'];
            $_SESSION['email'] = $user['email'];
            $_SESSION['user_type'] = $user['user_type'];
            
            // Update last login
            executeQuery("UPDATE users SET last_login = NOW() WHERE user_id = ?", [$user['user_id']]);
            
            // Redirect based on user type
            if ($user['user_type'] === 'admin') {
                redirect('admin/dashboard.php');
            } else {
                redirect('dashboard.php');
            }
        } else {
            $error = 'Invalid email or password.';
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Sign In - <?php echo SITE_NAME; ?> | Luxury Hotel Experience</title>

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
            --nav-height: 80px;
        }

        body {
            font-family: 'Lora', serif;
            background: linear-gradient(135deg, var(--luxury-black) 0%, var(--luxury-charcoal) 50%, #1a1a1a 100%);
            height: 100vh;
            position: relative;
            overflow: hidden;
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

        .luxury-auth-nav {
            height: var(--nav-height);
            padding: 0;
        }

        .luxury-auth-container {
            height: calc(100vh - var(--nav-height));
            padding: 0;
            margin: 0;
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .luxury-login-card {
            padding: 24px;
            margin: 0;
            overflow: hidden;
            background: linear-gradient(145deg, rgba(255, 255, 255, 0.95) 0%, rgba(248, 249, 250, 0.95) 100%);
            border-radius: 20px;
            box-shadow:
                0 20px 60px rgba(0, 0, 0, 0.3),
                0 8px 24px rgba(0, 0, 0, 0.15),
                inset 0 1px 0 rgba(255, 255, 255, 0.9);
            backdrop-filter: blur(20px);
            border: 1px solid rgba(212, 175, 55, 0.2);
            width: 100%;
        }

        .luxury-card-header {
            margin-bottom: 16px;
            text-align: center;
        }

        .header-icon {
            width: 48px;
            height: 48px;
            margin: 0 auto 12px;
            background: linear-gradient(135deg, var(--luxury-gold) 0%, #e6c547 100%);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.5rem;
            color: var(--luxury-black);
            box-shadow: 0 4px 16px rgba(212, 175, 55, 0.3);
        }

        .luxury-title {
            font-size: 1.6rem;
            margin-bottom: 4px;
            font-family: 'Cormorant Garamond', serif;
            font-weight: 600;
            color: var(--luxury-black);
        }

        .luxury-subtitle {
            font-size: 0.85rem;
            margin-bottom: 12px;
            color: #6a6a6a;
            font-style: italic;
        }

        .luxury-form {
            gap: 12px;
        }

        .luxury-form-group {
            margin-bottom: 8px;
        }

        .luxury-form-label {
            margin-bottom: 2px;
            font-size: 0.8rem;
        }

        .luxury-form-input {
            padding: 10px 14px;
            font-size: 0.9rem;
        }

        .luxury-checkbox-wrapper {
            margin: 4px 0;
        }

        .checkbox-text {
            font-size: 0.8rem;
        }

        .luxury-submit-btn {
            margin-top: 4px;
            padding: 12px 20px;
            font-size: 0.9rem;
        }

        .luxury-divider {
            margin: 12px 0;
        }

        .luxury-links {
            margin-top: 12px;
            display: flex;
            justify-content: center;
            gap: 8px;
            font-size: 0.8rem;
        }

        .luxury-link {
            padding: 6px 10px;
            font-size: 0.8rem;
        }

        .luxury-alert {
            padding: 8px 12px;
            margin-bottom: 12px;
            font-size: 0.8rem;
        }

        @media (max-height: 600px) {
            .luxury-auth-nav {
                --nav-height: 60px;
            }

            .luxury-login-card {
                padding: 16px;
            }

            .header-icon {
                width: 36px;
                height: 36px;
                font-size: 1.2rem;
                margin-bottom: 8px;
            }

            .luxury-title {
                font-size: 1.4rem;
                margin-bottom: 2px;
            }

            .luxury-subtitle {
                font-size: 0.75rem;
                margin-bottom: 8px;
            }

            .luxury-form-input {
                padding: 8px 12px;
            }

            .luxury-submit-btn {
                padding: 10px 16px;
            }
        }

        @media (max-width: 768px) {
            .luxury-login-card {
                padding: 20px;
                margin: 16px;
            }

            .luxury-links {
                flex-direction: column;
                align-items: center;
            }

            .link-separator {
                display: none;
            }
        }
    </style>
</head>
<body>
    <!-- Premium Navigation -->
    <nav class="luxury-auth-nav">
        <div class="container h-100">
            <div class="nav-content h-100">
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
                    <a href="../index.php" class="back-home-btn">
                        <i class="fas fa-arrow-left me-2"></i>
                        <span>Back to Home</span>
                    </a>
                </div>
            </div>
        </div>
    </nav>

    <!-- Premium Login Container -->
    <div class="luxury-auth-container">
        <div class="container">
            <div class="row justify-content-center">
                <div class="col-lg-5 col-md-7 col-sm-9">
                    <!-- Premium Login Card -->
                    <div class="luxury-login-card">
                        <!-- Card Header -->
                        <div class="luxury-card-header">
                            <div class="header-icon">
                                <i class="fas fa-user-circle"></i>
                            </div>
                            <h1 class="luxury-title">Welcome Back</h1>
                            <p class="luxury-subtitle">Sign in to your exclusive account</p>
                        </div>

                        <!-- Alert Messages -->
                        <?php if ($error): ?>
                            <div class="luxury-alert luxury-alert-error">
                                <div class="alert-icon">
                                    <i class="fas fa-exclamation-triangle"></i>
                                </div>
                                <div class="alert-content">
                                    <span class="alert-message"><?php echo $error; ?></span>
                                </div>
                            </div>
                        <?php endif; ?>

                        <?php if ($success): ?>
                            <div class="luxury-alert luxury-alert-success">
                                <div class="alert-icon">
                                    <i class="fas fa-check-circle"></i>
                                </div>
                                <div class="alert-content">
                                    <span class="alert-message"><?php echo $success; ?></span>
                                </div>
                            </div>
                        <?php endif; ?>

                        <!-- Premium Login Form -->
                        <form method="POST" action="" class="luxury-form">
                            <!-- Email Field -->
                            <div class="luxury-form-group">
                                <label for="email" class="luxury-form-label">
                                    <i class="fas fa-envelope label-icon"></i>
                                    Email Address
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

                            <!-- Password Field -->
                            <div class="luxury-form-group">
                                <label for="password" class="luxury-form-label">
                                    <i class="fas fa-lock label-icon"></i>
                                    Password
                                </label>
                                <div class="luxury-input-wrapper">
                                    <input type="password"
                                           class="luxury-form-input"
                                           id="password"
                                           name="password"
                                           placeholder="Enter your password"
                                           required>
                                    <button type="button" class="luxury-password-toggle" id="togglePassword">
                                        <i class="fas fa-eye"></i>
                                    </button>
                                    <div class="input-focus-line"></div>
                                </div>
                            </div>

                            <!-- Remember Me -->
                            <div class="luxury-form-group">
                                <div class="luxury-checkbox-wrapper">
                                    <input type="checkbox" class="luxury-checkbox" id="remember">
                                    <label for="remember" class="luxury-checkbox-label">
                                        <span class="checkbox-custom"></span>
                                        <span class="checkbox-text">Remember me for 30 days</span>
                                    </label>
                                </div>
                            </div>

                            <!-- Submit Button -->
                            <div class="luxury-form-group">
                                <button type="submit" class="luxury-submit-btn">
                                    <span class="btn-text">Sign In to Your Account</span>
                                    <i class="fas fa-arrow-right btn-icon"></i>
                                    <div class="btn-shimmer"></div>
                                </button>
                            </div>
                        </form>

                        <!-- Premium Divider -->
                        <div class="luxury-divider">
                            <div class="divider-line"></div>
                            <div class="divider-text">or</div>
                            <div class="divider-line"></div>
                        </div>

                        <!-- Premium Links -->
                        <div class="luxury-links">
                            <a href="forgot-password.php" class="luxury-link">
                                <i class="fas fa-key me-2"></i>
                                Forgot your password?
                            </a>
                            <div class="link-separator">•</div>
                            <a href="register.php" class="luxury-link luxury-link-primary">
                                <i class="fas fa-user-plus me-2"></i>
                                Create new account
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
        // Form validation and enhancement
        const form = document.querySelector('.luxury-form');
        const inputs = document.querySelectorAll('.luxury-form-input');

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

        // Submit button animation
        form.addEventListener('submit', function() {
            const submitBtn = document.querySelector('.luxury-submit-btn');
            submitBtn.classList.add('loading');
            submitBtn.querySelector('.btn-text').textContent = 'Signing you in...';
        });
    </script>
</body>
</html>
