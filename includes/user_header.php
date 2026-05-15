<?php
// Get current page for navigation highlighting
$current_page = basename($_SERVER['PHP_SELF'], '.php');

// Determine if we're in a subdirectory to adjust paths
$current_dir = dirname($_SERVER['PHP_SELF']);
$is_in_subdirectory = (strpos($current_dir, '/user') !== false || strpos($current_dir, '/admin') !== false);
$path_prefix = $is_in_subdirectory ? '../' : '';

// Special handling for bookings path
$bookings_path = $is_in_subdirectory ? '../user/bookings.php' : 'user/bookings.php';
?>

<!-- Premium Black Navigation -->
<link href="<?php echo $path_prefix; ?>assets/css/responsive-fixes.css?v=<?php echo time(); ?>" rel="stylesheet">
<nav class="navbar navbar-expand-lg luxury-nav fixed-top" id="mainNavbar">
    <div class="container">
        <a class="navbar-brand luxury-brand" href="<?php echo $path_prefix . (isLoggedIn() ? 'dashboard.php' : 'index.php'); ?>">
            <div class="brand-container">
                <div class="brand-icon">
                    <i class="fas fa-crown"></i>
                </div>
                <div class="brand-text">
                    <span class="brand-name">Evita</span>
                    <span class="brand-tagline">Hotel</span>
                </div>
            </div>
        </a>

        <button class="navbar-toggler luxury-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav">
            <span></span>
            <span></span>
            <span></span>
        </button>

        <div class="collapse navbar-collapse bg-dark" id="navbarNav">
            <?php if (isLoggedIn()): ?>
                <ul class="navbar-nav luxury-nav-links ms-auto me-4">
                    <li class="nav-item">
                        <a class="nav-link <?php echo $current_page == 'dashboard' ? 'active' : ''; ?>" href="<?php echo $path_prefix; ?>dashboard.php">Dashboard</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link <?php echo $current_page == 'search' ? 'active' : ''; ?>" href="<?php echo $path_prefix; ?>search.php">Book Room</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link <?php echo $current_page == 'bookings' ? 'active' : ''; ?>" href="<?php echo $bookings_path; ?>">My Bookings</a>
                    </li>
                </ul>

                <div class="luxury-nav-actions">
                    <div class="dropdown">
                        <a class="luxury-btn-primary dropdown-toggle" href="#" role="button" data-bs-toggle="dropdown">
                            <i class="fas fa-user me-2"></i><?php echo htmlspecialchars(($_SESSION['first_name'] ?? '') . ' ' . ($_SESSION['last_name'] ?? '')); ?>
                        </a>
                        <ul class="dropdown-menu bg-dark">
                            <li><a class="dropdown-item text-light" href="<?php echo $path_prefix; ?>profile.php">Profile</a></li>
                            <li><a class="dropdown-item text-light" href="<?php echo $bookings_path; ?>">My Bookings</a></li>
                            <li><hr class="dropdown-divider"></li>
                            <li><a class="dropdown-item text-light" href="<?php echo $path_prefix; ?>auth/logout.php">Logout</a></li>
                        </ul>
                    </div>
                </div>
            <?php else: ?>
                <ul class="navbar-nav luxury-nav-links ms-auto me-4">
                    <li class="nav-item">
                        <a class="nav-link <?php echo $current_page == 'index' ? 'active' : ''; ?>" href="<?php echo $path_prefix; ?>index.php">Home</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link <?php echo $current_page == 'search' ? 'active' : ''; ?>" href="<?php echo $path_prefix; ?>search.php">Search</a>
                    </li>
                </ul>

                <div class="luxury-nav-actions">
                    <a href="<?php echo $path_prefix; ?>auth/login.php" class="luxury-login">Sign In</a>
                    <a href="<?php echo $path_prefix; ?>auth/register.php" class="luxury-btn-primary">Join Now</a>
                </div>
            <?php endif; ?>
        </div>
    </div>
</nav>

<style>
/* Premium Header Navigation - Luxury Hotel Standards */
.luxury-nav {
    background: rgba(26, 26, 26, 0.95) !important;
    backdrop-filter: blur(20px) !important;
    -webkit-backdrop-filter: blur(20px) !important;
    z-index: 1030 !important;
}

.navbar-collapse {
    background: rgba(26, 26, 26, 0.95) !important;
    backdrop-filter: blur(10px) !important;
    -webkit-backdrop-filter: blur(10px) !important;
}

.luxury-nav-links .nav-link {
    color: rgba(255, 255, 255, 0.9) !important;
    font-family: 'Cormorant Garamond', serif !important;
    font-weight: 500 !important;
    font-size: 1.125rem !important;
    letter-spacing: 0.8px !important;
    padding: 1rem 1.75rem !important;
    border-radius: 0 !important;
    transition: all 0.4s cubic-bezier(0.25, 0.46, 0.45, 0.94) !important;
    position: relative !important;
    text-decoration: none !important;
    background: transparent !important;
    border: none !important;
    text-transform: none !important;
}

.luxury-nav-links .nav-link::after {
    content: '';
    position: absolute;
    bottom: -2px;
    left: 50%;
    width: 0;
    height: 1px;
    background: linear-gradient(90deg, transparent, #d4af37, transparent);
    transition: all 0.4s cubic-bezier(0.25, 0.46, 0.45, 0.94);
    transform: translateX(-50%);
    opacity: 0;
}

.luxury-nav-links .nav-link::before {
    content: '';
    position: absolute;
    top: 0;
    left: 0;
    right: 0;
    bottom: 0;
    background: linear-gradient(135deg, rgba(212, 175, 55, 0.08), rgba(244, 208, 63, 0.05));
    opacity: 0;
    transition: all 0.4s cubic-bezier(0.25, 0.46, 0.45, 0.94);
    border-radius: 6px;
}

.luxury-nav-links .nav-link:hover {
    color: #d4af37 !important;
    transform: translateY(-1px) !important;
}

.luxury-nav-links .nav-link:hover::after {
    width: 60%;
    opacity: 1;
}

.luxury-nav-links .nav-link:hover::before {
    opacity: 1;
}

.luxury-nav-links .nav-link.active {
    color: #d4af37 !important;
    font-weight: 600 !important;
}

.luxury-nav-links .nav-link.active::after {
    width: 60%;
    opacity: 1;
    height: 2px;
}

.luxury-nav-links .nav-link.active::before {
    opacity: 0.7;
}

/* Header User Button Override - Gold Theme */
.luxury-nav-actions .luxury-btn-primary {
    background: linear-gradient(135deg, #d4af37 0%, #f4d03f 100%) !important;
    color: white !important;
    border: none;
    box-shadow: 0 4px 16px rgba(212, 175, 55, 0.3);
    font-family: 'Montserrat', sans-serif;
    font-weight: 500;
    transition: all 0.3s ease;
}

.luxury-nav-actions .luxury-btn-primary:hover {
    background: linear-gradient(135deg, #f4d03f 0%, #d4af37 100%) !important;
    color: white !important;
    transform: translateY(-2px);
    box-shadow: 0 8px 24px rgba(212, 175, 55, 0.4);
}

.luxury-nav-actions .luxury-btn-primary i {
    color: white !important;
}

.luxury-nav-actions .luxury-btn-primary:hover i {
    color: white !important;
}

/* Premium Brand Styling */
.luxury-brand {
    transition: all 0.3s ease !important;
}

.luxury-brand:hover {
    transform: translateY(-1px) !important;
}

.luxury-brand .brand-name {
    color: #d4af37 !important;
    font-family: 'Cormorant Garamond', serif !important;
    font-weight: 600 !important;
    font-size: 1.75rem !important;
    letter-spacing: 1px !important;
}

.luxury-brand .brand-tagline {
    color: rgba(255, 255, 255, 0.85) !important;
    font-family: 'Montserrat', sans-serif !important;
    font-weight: 300 !important;
    font-size: 0.875rem !important;
    letter-spacing: 2px !important;
    text-transform: uppercase !important;
}

.luxury-brand .brand-icon {
    background: linear-gradient(135deg, #d4af37, #f4d03f) !important;
    -webkit-background-clip: text !important;
    -webkit-text-fill-color: transparent !important;
    background-clip: text !important;
}

.luxury-brand .brand-icon i {
    font-size: 1.5rem !important;
}

/* Mobile Premium Navigation */
@media (max-width: 991.98px) {
    .navbar-collapse {
        position: absolute !important;
        top: 100% !important;
        left: 0 !important;
        right: 0 !important;
        padding: 1rem !important;
        border-radius: 0 0 8px 8px !important;
        border: 1px solid rgba(212, 175, 55, 0.1) !important;
        margin-top: 0 !important;
        z-index: 1030 !important;
    }

    .luxury-nav-links {
        background: transparent !important;
    }

    .luxury-nav-links .nav-link {
        color: rgba(255, 255, 255, 0.9) !important;
        padding: 1rem !important;
        margin: 0.25rem 0 !important;
        border-radius: 6px !important;
    }

    .luxury-nav-links .nav-link:hover {
        background: rgba(212, 175, 55, 0.1) !important;
        transform: translateX(8px) !important;
    }
}

/* Hero Section Spacing */
.luxury-hero {
    padding-top: calc(80px + 2rem) !important;
    margin-top: -80px !important;
}

@media (max-width: 991.98px) {
    .luxury-hero {
        padding-top: calc(70px + 1rem) !important;
        margin-top: -70px !important;
    }
}
</style>
