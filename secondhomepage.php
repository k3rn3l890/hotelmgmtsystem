<?php
require_once 'config/config.php';
// You might need to add other PHP logic here if required for dynamic content
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>FindStays - Your Ultimate Hotel Booking Platform</title>
    <meta name="description" content="Welcome to our hotel booking platform, where your travel experience becomes easier and more enjoyable. With our platform, you can discover the perfect accommodation for your stay worldwide.">

    <!-- Preload critical resources -->
    <link rel="preload" href="https://fonts.googleapis.com/css2?family=Montserrat:wght@300;400;500;600;700;800&family=Cormorant+Garamond:ital,wght@0,300;0,400;0,500;0,600;0,700;1,300;1,400;1,500&family=Lora:ital,wght@0,300;0,400;0,500;0,600;1,300;1,400;1,500&display=swap" as="style">

    <!-- Bootstrap CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- Font Awesome -->
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <!-- Google Fonts - Professional Luxury Hotel Typography -->
    <link href="https://fonts.googleapis.com/css2?family=Montserrat:wght@300;400;500;600;700;800&family=Cormorant+Garamond:ital,wght@0,300;0,400;0,500;0,600;0,700;1,300;1,400;1,500&family=Lora:ital,wght@0,300;0,400;0,500;0,600;1,300;1,400;1,500&display=swap" rel="stylesheet">
    <!-- AOS Animation Library -->
    <link href="https://unpkg.com/aos@2.3.1/dist/aos.css" rel="stylesheet">
    <!-- Custom CSS -->
    <link href="assets/css/style.css" rel="stylesheet">
    <link href="assets/css/responsive-fixes.css" rel="stylesheet">

    <style>
        /* Inline styles from index.php and includes/user_header.php adapted for secondhomepage.php */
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

        .hero-section {
            position: relative !important;
            min-height: 100vh !important;
            padding-top: 80px !important;
            margin-top: -80px !important;
            z-index: 1 !important;
            overflow: hidden !important;
            background-image: url('assets/images/rooms/custom/room_43_1.jpg'); /* Placeholder image, replace with actual background image from design */
            background-size: cover;
            background-position: center;
        }

        .hero-video-overlay {
            position: absolute !important;
            top: 0 !important;
            left: 0 !important;
            width: 100% !important;
            height: 100% !important;
            background: linear-gradient(to bottom, rgba(0,0,0,0.7) 0%, rgba(0,0,0,0.5) 100%) !important;
        }

        .hero-content {
            position: relative !important;
            z-index: 2 !important;
            padding: calc(80px + 4rem) 0 4rem !important;
        }

        @media (max-width: 991.98px) {
            .hero-section {
                padding-top: 70px !important;
                margin-top: -70px !important;
            }

            .hero-content {
                padding: calc(70px + 2rem) 0 2rem !important;
            }
        }

        /* Premium Header Navigation - Luxury Hotel Standards */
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

        /* Specific styles for the second homepage based on image */
        body {
            font-family: 'Montserrat', sans-serif;
            color: #333;
            line-height: 1.6;
            margin: 0;
            padding: 0;
            background-color: #f8f8f8; /* Light background as seen in image */
        }

        .hero-section {
            background-image: url('assets/images/custom/hero-bg.jpg'); /* Adjust path as needed */
            background-size: cover;
            background-position: center;
            color: white;
            padding: 150px 0;
            text-align: center;
            position: relative;
        }

        .hero-section::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: rgba(0, 0, 0, 0.5); /* Overlay to darken background image */
            z-index: 1;
        }

        .hero-content {
            position: relative;
            z-index: 2;
            max-width: 900px;
            margin: 0 auto;
            padding: 0 20px;
        }

        .hero-content h1 {
            font-family: 'Cormorant Garamond', serif;
            font-size: 4.5rem;
            font-weight: 700;
            margin-bottom: 20px;
            line-height: 1.1;
        }

        .hero-content p {
            font-size: 1.2rem;
            margin-bottom: 40px;
            line-height: 1.5;
        }

        .search-form-container {
            background-color: rgba(255, 255, 255, 0.9);
            border-radius: 10px;
            padding: 25px;
            display: flex;
            justify-content: space-around;
            align-items: center;
            flex-wrap: wrap;
            box-shadow: 0 10px 30px rgba(0, 0, 0, 0.2);
        }

        .search-form-group {
            flex: 1;
            min-width: 200px;
            margin: 10px;
        }

        .search-form-group label {
            display: block;
            font-weight: 600;
            margin-bottom: 8px;
            color: #555;
            text-align: left;
        }

        .search-form-group input,
        .search-form-group select {
            width: 100%;
            padding: 12px 15px;
            border: 1px solid #ddd;
            border-radius: 5px;
            font-size: 1rem;
            color: #333;
        }

        .search-form-group input::placeholder {
            color: #bbb;
        }

        .search-button {
            background-color: #222;
            color: white;
            padding: 15px 30px;
            border: none;
            border-radius: 5px;
            font-size: 1.1rem;
            cursor: pointer;
            transition: background-color 0.3s ease;
            margin: 10px;
        }

        .search-button:hover {
            background-color: #333;
        }

        .stats-section {
            background-color: #222;
            color: white;
            padding: 50px 0;
            text-align: center;
        }

        .stat-item {
            margin-bottom: 30px;
        }

        .stat-item h2 {
            font-size: 3rem;
            font-weight: 700;
            color: #d4af37;
        }

        .stat-item p {
            font-size: 1.1rem;
            color: rgba(255, 255, 255, 0.8);
        }

        /* General Section Styling */
        .section-padding {
            padding: 80px 0;
        }

        .section-heading {
            text-align: center;
            margin-bottom: 60px;
        }

        .section-heading h2 {
            font-family: 'Cormorant Garamond', serif;
            font-size: 3.5rem;
            font-weight: 700;
            color: #333;
            margin-bottom: 15px;
        }

        .section-heading p {
            font-size: 1.1rem;
            color: #777;
            max-width: 700px;
            margin: 0 auto;
        }

        /* Hotel Card Styling */
        .hotel-card {
            background-color: white;
            border-radius: 10px;
            box-shadow: 0 5px 20px rgba(0, 0, 0, 0.1);
            overflow: hidden;
            margin-bottom: 30px;
            transition: transform 0.3s ease, box-shadow 0.3s ease;
            cursor: pointer;
        }

        .hotel-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 10px 30px rgba(0, 0, 0, 0.15);
        }

        .hotel-card img {
            width: 100%;
            height: 220px;
            object-fit: cover;
        }

        .hotel-card-body {
            padding: 20px;
        }

        .hotel-card-body h5 {
            font-family: 'Cormorant Garamond', serif;
            font-size: 1.5rem;
            font-weight: 600;
            margin-bottom: 5px;
        }

        .hotel-card-body p {
            font-size: 0.95rem;
            color: #777;
            margin-bottom: 10px;
        }

        .hotel-card-body .stars i {
            color: #d4af37;
            margin-right: 2px;
        }

        .hotel-card-body .visitors {
            font-size: 0.85rem;
            color: #999;
            margin-left: 10px;
        }

        .book-now-btn {
            background-color: #222;
            color: white;
            padding: 10px 20px;
            border: none;
            border-radius: 5px;
            font-size: 0.95rem;
            margin-top: 15px;
            transition: background-color 0.3s ease;
        }

        .book-now-btn:hover {
            background-color: #333;
        }

        /* Testimonials Section */
        .testimonials-section {
            background-color: #222;
            color: white;
            padding: 80px 0;
        }

        .testimonial-card {
            background-color: rgba(255, 255, 255, 0.05);
            border-radius: 10px;
            padding: 30px;
            margin-bottom: 30px;
        }

        .testimonial-card .quote-icon {
            font-size: 2rem;
            color: #d4af37;
            margin-bottom: 15px;
        }

        .testimonial-card p {
            font-size: 1.1rem;
            line-height: 1.6;
            margin-bottom: 20px;
        }

        .testimonial-author {
            display: flex;
            align-items: center;
        }

        .testimonial-author img {
            width: 60px;
            height: 60px;
            border-radius: 50%;
            object-fit: cover;
            margin-right: 15px;
            border: 2px solid #d4af37;
        }

        .author-info h6 {
            margin: 0;
            font-size: 1.1rem;
            font-weight: 600;
            color: white;
        }

        .author-info span {
            font-size: 0.9rem;
            color: rgba(255, 255, 255, 0.7);
        }

        /* Footer Styling */
        .site-footer {
            background-color: #1a1a1a;
            color: white;
            padding: 60px 0;
            font-size: 0.9rem;
        }

        .site-footer h5 {
            color: #d4af37;
            font-family: 'Cormorant Garamond', serif;
            margin-bottom: 20px;
        }

        .site-footer ul {
            list-style: none;
            padding: 0;
        }

        .site-footer ul li {
            margin-bottom: 10px;
        }

        .site-footer ul li a {
            color: rgba(255, 255, 255, 0.7);
            text-decoration: none;
            transition: color 0.3s ease;
        }

        .site-footer ul li a:hover {
            color: #d4af37;
        }

        .newsletter-form input {
            background-color: rgba(255, 255, 255, 0.1);
            border: 1px solid rgba(255, 255, 255, 0.2);
            color: white;
            padding: 10px 15px;
            border-radius: 5px;
            margin-bottom: 10px;
            width: 100%;
        }

        .newsletter-form input::placeholder {
            color: rgba(255, 255, 255, 0.5);
        }

        .newsletter-form button {
            background-color: #d4af37;
            color: #1a1a1a;
            border: none;
            padding: 10px 20px;
            border-radius: 5px;
            cursor: pointer;
            transition: background-color 0.3s ease;
        }

        .newsletter-form button:hover {
            background-color: #f4d03f;
        }
    </style>
</head>
<body>
    <!-- Premium Black Navigation - Adapted for FindStays -->
    <nav class="navbar navbar-expand-lg luxury-nav fixed-top" id="mainNavbar">
        <div class="container">
            <a class="navbar-brand luxury-brand" href="index.php">
                <div class="brand-container">
                    <div class="brand-icon">
                        <i class="fas fa-search-location"></i> <!-- Changed icon for FindStays -->
                    </div>
                    <div class="brand-text">
                        <span class="brand-name">FindStays</span>
                    </div>
                </div>
            </a>

            <button class="navbar-toggler luxury-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav">
                <span></span>
                <span></span>
                <span></span>
            </button>

            <div class="collapse navbar-collapse bg-dark" id="navbarNav">
                <ul class="navbar-nav luxury-nav-links ms-auto me-4">
                    <li class="nav-item">
                        <a class="nav-link active" href="secondhomepage.php">Home</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="search.php">Search</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="#">Blog</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="#">About Us</a>
                    </li>
                </ul>

                <div class="luxury-nav-actions">
                    <a href="auth/login.php" class="luxury-login">Sign In</a>
                    <a href="auth/register.php" class="luxury-btn-primary">Register</a>
                </div>
            </div>
        </div>
    </nav>

    <!-- Hero Section -->
    <section class="hero-section">
        <div class="hero-video-overlay"></div>
        <div class="container hero-content text-center">
            <h1 class="display-1 fw-bold mb-4" data-aos="fade-up" data-aos-duration="1000">Stay Quietly,<br>With No Worries</h1>
            <p class="lead mb-5" data-aos="fade-up" data-aos-delay="200" data-aos-duration="1000">Welcome to our hotel booking platform, where your travel experience becomes easier and more enjoyable. With our platform, you can discover the perfect accommodation for your stay worldwide...</p>

            <div class="search-form-container" data-aos="fade-up" data-aos-delay="400" data-aos-duration="1000">
                <div class="search-form-group">
                    <label for="location"><i class="fas fa-map-marker-alt"></i> Location</label>
                    <input type="text" id="location" placeholder="Type location">
                </div>
                <div class="search-form-group">
                    <label for="person"><i class="fas fa-user"></i> Person</label>
                    <select id="person">
                        <option value="">Person</option>
                        <option value="1">1 Person</option>
                        <option value="2">2 Persons</option>
                        <option value="3">3 Persons</option>
                        <option value="4">4 Persons</option>
                    </select>
                </div>
                <div class="search-form-group">
                    <label for="check-in"><i class="fas fa-calendar-alt"></i> Check-in</label>
                    <input type="date" id="check-in">
                </div>
                <div class="search-form-group">
                    <label for="check-out"><i class="fas fa-calendar-alt"></i> Check-out</label>
                    <input type="date" id="check-out">
                </div>
                <button class="search-button"><i class="fas fa-search"></i> Search</button>
            </div>
        </div>
    </section>

    <!-- Statistics Section (Right side of hero image) -->
    <section class="stats-section py-5">
        <div class="container">
            <div class="row">
                <div class="col-md-4 stat-item">
                    <h2>12k+</h2>
                    <p>Satisfied Visitors</p>
                </div>
                <div class="col-md-4 stat-item">
                    <h2>4.5k+</h2>
                    <p>Amazing TourGuide</p>
                </div>
                <div class="col-md-4 stat-item">
                    <h2>2k+</h2>
                    <p>Special Travel Trip</p>
                </div>
            </div>
        </div>
    </section>

    <!-- Our Most Amazing Visited Hotel on 2023! Section -->
    <section class="section-padding">
        <div class="container">
            <div class="section-heading">
                <h2>Our Most Amazing Visited Hotel on 2023!</h2>
                <p>Take a look our best choice for the hotels of the year, we pick the hotels from our amazing visitors</p>
            </div>
            <div class="row">
                <!-- Oasis Sands Resort Homestay -->
                <div class="col-md-6 mb-4">
                    <div class="hotel-card">
                        <img src="assets/images/rooms/custom/room_1_1.jpg" alt="Oasis Sands Resort Homestay">
                        <div class="hotel-card-body">
                            <h5>Oasis Sands Resort Homestay</h5>
                            <p>Palm Jumeirah, Dubai</p>
                            <div class="d-flex align-items-center">
                                <div class="stars">
                                    <i class="fas fa-star"></i><i class="fas fa-star"></i><i class="fas fa-star"></i><i class="fas fa-star"></i><i class="fas fa-star"></i>
                                </div>
                                <span class="visitors">(218 Visitors)</span>
                                <a href="#" class="ms-auto"><i class="fas fa-arrow-right"></i></a>
                            </div>
                        </div>
                    </div>
                </div>
                <!-- Blue Saroza Drogba Comfort Hotel -->
                <div class="col-md-6 mb-4">
                    <div class="hotel-card">
                        <img src="assets/images/rooms/custom/room_2_1.jpg" alt="Blue Saroza Drogba Comfort Hotel">
                        <div class="hotel-card-body">
                            <h5>Blue Saroza Drogba Comfort Hotel</h5>
                            <p>Surabaya, Indonesia</p>
                            <div class="d-flex align-items-center">
                                <div class="stars">
                                    <i class="fas fa-star"></i><i class="fas fa-star"></i><i class="fas fa-star"></i><i class="fas fa-star"></i>
                                </div>
                                <span class="visitors">(104 Visitors)</span>
                                <a href="#" class="ms-auto"><i class="fas fa-arrow-right"></i></a>
                            </div>
                        </div>
                    </div>
                </div>
                <!-- Luxury Comfort Stays Hotel Indonesia -->
                <div class="col-md-6 mb-4">
                    <div class="hotel-card">
                        <img src="assets/images/rooms/custom/room_3_1.jpg" alt="Luxury Comfort Stays Hotel Indonesia">
                        <div class="hotel-card-body">
                            <h5>Luxury Comfort Stays Hotel Indonesia</h5>
                            <p>Malang, Indonesia</p>
                            <div class="d-flex align-items-center">
                                <div class="stars">
                                    <i class="fas fa-star"></i><i class="fas fa-star"></i><i class="fas fa-star"></i><i class="fas fa-star"></i><i class="fas fa-star"></i>
                                </div>
                                <span class="visitors">(102 Visitors)</span>
                                <a href="#" class="ms-auto"><i class="fas fa-arrow-right"></i></a>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- Explore Our Best List 5-Stars Hotel! Section -->
    <section class="section-padding" style="background-color: #f8f8f8;">
        <div class="container">
            <div class="section-heading d-flex justify-content-between align-items-center">
                <div>
                    <h2>Explore Our Best List<br>5-Stars Hotel!</h2>
                </div>
                <div class="d-flex align-items-center">
                    <p class="mb-0 me-3">We understand that every traveler has different preferences. That's why our platform's good</p>
                    <div class="input-group search-hotel-input">
                        <input type="text" class="form-control" placeholder="Find hotel">
                        <button class="btn btn-outline-secondary" type="button"><i class="fas fa-search"></i></button>
                    </div>
                </div>
            </div>
            <div class="row">
                <!-- Emerald Valley Lodge -->
                <div class="col-md-4 mb-4">
                    <div class="hotel-card">
                        <img src="assets/images/rooms/custom/room_43_1.jpg" alt="Emerald Valley Lodge">
                        <div class="hotel-card-body">
                            <h5>Emerald Valley Lodge</h5>
                            <p>New Zealand, Australia</p>
                            <div class="d-flex justify-content-between align-items-center">
                                <div class="stars">
                                    <i class="fas fa-star"></i><i class="fas fa-star"></i><i class="fas fa-star"></i><i class="fas fa-star"></i><i class="fas fa-star"></i>
                                </div>
                                <span class="visitors">(2612 Visitors)</span>
                            </div>
                            <button class="book-now-btn">Book now</button>
                        </div>
                    </div>
                </div>
                <!-- Golden Horizon Hotel -->
                <div class="col-md-4 mb-4">
                    <div class="hotel-card">
                        <img src="assets/images/rooms/custom/room_44_1.jpg" alt="Golden Horizon Hotel">
                        <div class="hotel-card-body">
                            <h5>Golden Horizon Hotel</h5>
                            <p>New York, USA</p>
                            <div class="d-flex justify-content-between align-items-center">
                                <div class="stars">
                                    <i class="fas fa-star"></i><i class="fas fa-star"></i><i class="fas fa-star"></i><i class="fas fa-star"></i><i class="fas fa-star"></i>
                                </div>
                                <span class="visitors">(212 Visitors)</span>
                            </div>
                            <button class="book-now-btn">Book now</button>
                        </div>
                    </div>
                </div>
                <!-- Whispering Pines Retreat -->
                <div class="col-md-4 mb-4">
                    <div class="hotel-card">
                        <img src="assets/images/rooms/custom/room_43_1.jpg" alt="Whispering Pines Retreat">
                        <div class="hotel-card-body">
                            <h5>Whispering Pines Retreat</h5>
                            <p>Malang, Indonesia</p>
                            <div class="d-flex justify-content-between align-items-center">
                                <div class="stars">
                                    <i class="fas fa-star"></i><i class="fas fa-star"></i><i class="fas fa-star"></i><i class="fas fa-star"></i><i class="fas fa-star"></i>
                                </div>
                                <span class="visitors">(8127 Visitors)</span>
                            </div>
                            <button class="book-now-btn">Book now</button>
                        </div>
                    </div>
                </div>
                <!-- Paradise Cove Retreat -->
                <div class="col-md-4 mb-4">
                    <div class="hotel-card">
                        <img src="assets/images/rooms/custom/room_44_1.jpg" alt="Paradise Cove Retreat">
                        <div class="hotel-card-body">
                            <h5>Paradise Cove Retreat</h5>
                            <p>Tokyo, Japan</p>
                            <div class="d-flex justify-content-between align-items-center">
                                <div class="stars">
                                    <i class="fas fa-star"></i><i class="fas fa-star"></i><i class="fas fa-star"></i><i class="fas fa-star"></i><i class="fas fa-star"></i>
                                </div>
                                <span class="visitors">(237 Visitors)</span>
                            </div>
                            <button class="book-now-btn">Book now</button>
                        </div>
                    </div>
                </div>
                <!-- Sunset Vista Resort -->
                <div class="col-md-4 mb-4">
                    <div class="hotel-card">
                        <img src="assets/images/rooms/custom/room_43_1.jpg" alt="Sunset Vista Resort">
                        <div class="hotel-card-body">
                            <h5>Sunset Vista Resort</h5>
                            <p>Jakarta, Indonesia</p>
                            <div class="d-flex justify-content-between align-items-center">
                                <div class="stars">
                                    <i class="fas fa-star"></i><i class="fas fa-star"></i><i class="fas fa-star"></i><i class="fas fa-star"></i><i class="fas fa-star"></i>
                                </div>
                                <span class="visitors">(493 Visitors)</span>
                            </div>
                            <button class="book-now-btn">Book now</button>
                        </div>
                    </div>
                </div>
                <!-- Enchanted Meadows -->
                <div class="col-md-4 mb-4">
                    <div class="hotel-card">
                        <img src="assets/images/rooms/custom/room_44_1.jpg" alt="Enchanted Meadows">
                        <div class="hotel-card-body">
                            <h5>Enchanted Meadows</h5>
                            <p>Kuala Lumpur, Malaysia</p>
                            <div class="d-flex justify-content-between align-items-center">
                                <div class="stars">
                                    <i class="fas fa-star"></i><i class="fas fa-star"></i><i class="fas fa-star"></i><i class="fas fa-star"></i><i class="fas fa-star"></i>
                                </div>
                                <span class="visitors">(101 Visitors)</span>
                            </div>
                            <button class="book-now-btn">Book now</button>
                        </div>
                    </div>
                </div>
            </div>
            <div class="text-center mt-4">
                <button class="btn btn-outline-dark px-5 py-3">View More</button>
            </div>
        </div>
    </section>

    <!-- Testimonials Section -->
    <section class="testimonials-section">
        <div class="container">
            <div class="section-heading text-white">
                <h2>Let's Hear How Their Experiences Use Our Platform</h2>
            </div>
            <div class="row">
                <!-- Testimonial 1 -->
                <div class="col-md-4 mb-4">
                    <div class="testimonial-card">
                        <i class="fas fa-quote-left quote-icon"></i>
                        <p>"As a business traveler, time is of the essence, and the hotel booking platform has been a time-saver. I can quickly search for nearby hotels."</p>
                        <div class="testimonial-author">
                            <img src="assets/images/uploads/profiles/profile1.jpg" alt="BagaKara">
                            <div class="author-info">
                                <h6>BagaKara</h6>
                                <span>Indonesia</span>
                            </div>
                        </div>
                    </div>
                </div>
                <!-- Testimonial 2 -->
                <div class="col-md-4 mb-4">
                    <div class="testimonial-card">
                        <i class="fas fa-quote-left quote-icon"></i>
                        <p>"I used to spend hours searching for hotels and comparing prices, but ever since I started using a hotel booking platform, it has simplified the entire process."</p>
                        <div class="testimonial-author">
                            <img src="assets/images/uploads/profiles/profile2.jpg" alt="Steven Wart">
                            <div class="author-info">
                                <h6>Steven Wart</h6>
                                <span>USA</span>
                            </div>
                        </div>
                    </div>
                </div>
                <!-- Testimonial 3 -->
                <div class="col-md-4 mb-4">
                    <div class="testimonial-card">
                        <i class="fas fa-quote-left quote-icon"></i>
                        <p>"Booking has never been easier! This platform has completely changed how I find and compare hotels. I love how I can easily manage my reservations and explore new destinations with confidence."</p>
                        <div class="testimonial-author">
                            <img src="assets/images/uploads/profiles/profile3.jpg" alt="Surya Andara">
                            <div class="author-info">
                                <h6>Surya Andara</h6>
                                <span>Architech, Australia</span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- Site Footer -->
    <footer class="site-footer">
        <div class="container">
            <div class="row">
                <div class="col-md-3">
                    <h5>Page</h5>
                    <ul>
                        <li><a href="#">Home</a></li>
                        <li><a href="#">Search</a></li>
                        <li><a href="#">Blog</a></li>
                        <li><a href="#">About Us</a></li>
                    </ul>
                </div>
                <div class="col-md-3">
                    <h5>Features</h5>
                    <ul>
                        <li><a href="#">Find Hotels</a></li>
                        <li><a href="#">Book Hotels</a></li>
                        <li><a href="#">Reviews</a></li>
                    </ul>
                </div>
                <div class="col-md-3">
                    <h5>Cookies</h5>
                    <ul>
                        <li><a href="#">Data Collect</a></li>
                        <li><a href="#">Terms</a></li>
                        <li><a href="#">Privacy</a></li>
                        <li><a href="#">Laws</a></li>
                    </ul>
                </div>
                <div class="col-md-3">
                    <h5>Don't Wanna Miss Our Offers?</h5>
                    <p>You guys better subscribe to our daily news letter!</p>
                    <form class="newsletter-form">
                        <input type="email" placeholder="Your email@gmail.com">
                        <button type="submit">Subscribe</button>
                    </form>
                </div>
            </div>
            <hr class="my-4" style="border-color: rgba(255, 255, 255, 0.1);">
            <div class="text-center">
                <p>&copy; <?php echo date("Y"); ?> FindStays. All rights reserved.</p>
            </div>
        </div>
    </footer>

    <!-- Bootstrap Bundle with Popper -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <!-- AOS Animate on Scroll-->
    <script src="https://unpkg.com/aos@2.3.1/dist/aos.js"></script>
    <script>
        AOS.init({
            duration: 800,
            once: true,
            offset: 50,
        });
    </script>
    <!-- Custom JS -->
    <script src="assets/js/main.js"></script>
</body>
</html>