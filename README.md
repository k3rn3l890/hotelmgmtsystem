# Evita Hotel - World-Class Luxury Booking System

## Table of Contents
1. [Project Overview](#project-overview)
2. [Core Features](#core-features)
3. [System Requirements](#system-requirements)
4. [Installation and Setup](#installation-and-setup)
5. [Usage Guidelines](#usage-guidelines)
6. [Admin Credential Reset](#admin-credential-reset)
7. [Security Best Practices](#security-best-practices)
8. [Maintenance Procedures](#maintenance-procedures)
9. [Troubleshooting](#troubleshooting)
10. [Contribution Guidelines](#contribution-guidelines)
11. [License](#license)
12. [Contact](#contact)

---

## Project Overview

Evita Hotel is a comprehensive hotel booking system designed for premium hospitality experiences. The platform provides a complete end-to-end solution for managing hotel reservations, room inventory, guest relations, and financial operations.

This system serves two primary user groups:
- **Guests**: Browse available rooms, make reservations, manage bookings, and submit reviews
- **Administrators**: Manage all aspects of hotel operations through an executive dashboard

---

## Core Features

### Guest Features
- User Registration and Authentication: Secure account creation and login with password hashing
- Room Search and Filtering: Real-time availability search with date selection and category filtering
- Interactive Booking Process: Seamless booking flow with instant confirmation
- Multiple Payment Methods: Support for Visa, MasterCard, MoMo Pay, Google Pay, Apple Pay, and Bank Transfer
- Booking Management: View, modify, and cancel reservations
- Review System: Rate and review completed stays

### Administrator Features
- Executive Dashboard: Real-time analytics and key performance metrics
- Booking Management: View, confirm, and manage all reservations
- Room Management: Add, edit, and manage room inventory with image galleries
- Guest Management: Customer database and communication
- Financial Reports: Revenue tracking and payment analytics
- System Settings: Hotel configuration and preferences

---

## System Requirements

### Server Requirements
- XAMPP (Apache + MySQL + PHP)
- PHP 8.0 or higher
- MySQL 8.0 or higher
- Apache Web Server

### Client Requirements
- Modern web browser (Chrome, Firefox, Safari, Edge)
- JavaScript enabled
- Internet connection for CDN resources

---

## Installation and Setup

### Step 1: Download and Install XAMPP
1. Download XAMPP from https://www.apachefriends.org/
2. Install XAMPP and start Apache and MySQL services

### Step 2: Setup Project Files
1. Navigate to the XAMPP htdocs directory
2. Ensure the project files are located in `C:\xampp\htdocs\booking_hotel`

### Step 3: Database Setup
1. Open phpMyAdmin at http://localhost/phpmyadmin
2. Import the database schema:
   - Click the "Import" tab
   - Choose file: `database/evita_hotel.sql`
   - Click "Go" to execute
3. (Optional) Import sample data if available

### Step 4: Configuration
1. Update database credentials in `config/database.php` if needed:
   ```php
   private $host = 'localhost';
   private $db_name = 'evita_hotel';
   private $username = 'root';
   private $password = '';
   ```

2. Update site URL in `config/config.php`:
   ```php
   define('SITE_URL', 'http://localhost/booking_hotel');
   ```

### Step 5: File Permissions
Ensure the following directories are writable:
- `assets/uploads/`
- `assets/uploads/rooms/`
- `assets/uploads/profiles/`

### Step 6: Verify Installation
1. Access the site at http://localhost/booking_hotel
2. Test the admin login using the default credentials

---

## Usage Guidelines

### Default Login Credentials

#### Administrator Account
- Email: admin@evitahotel.com
- Password: admin123

#### Guest Accounts
Create a new account through the registration page, or use sample accounts if sample data was imported.

### Guest Workflow
1. Register or log in to your account
2. Browse available rooms or use the search functionality
3. Select check-in and check-out dates
4. Choose a room and complete the booking process
5. Proceed through payment
6. Manage bookings through your account dashboard

### Administrator Workflow
1. Log in to the admin dashboard
2. Monitor key metrics and analytics
3. Manage bookings, rooms, and guests
4. Generate reports as needed
5. Configure system settings

---

## Admin Credential Reset

This section describes the process for resetting or restoring administrator access to the system.

### Step-by-Step Reset Instructions

1. **Access the Reset Script**
   - Navigate to: `http://localhost/booking_hotel/admin/create_admin.php`
   - This script can be accessed without prior authentication

2. **Review Current Status**
   - The script will display whether an admin user already exists
   - If an admin exists, it will show the current admin email and name

3. **Initiate Reset**
   - Click the button labeled either "Create Admin User" or "Update Admin Password"
   - The script will automatically:
     - Create a new admin user if none exists
     - Reset the password to `admin123` if an admin already exists

4. **Verify Reset Success**
   - A success message will confirm the operation completed
   - Log in using the default credentials

5. **Post-Reset Security**
   - Immediately change the admin password after logging in
   - Delete or secure the `create_admin.php` script

### System Requirements for Successful Execution
- Web server (Apache) must be running
- MySQL database must be accessible
- Database connection settings in `config/database.php` must be correct
- PHP must have write access to the database

### Security Protocols
- The script uses PHP's `password_hash()` function with the default algorithm for secure password storage
- No plaintext passwords are stored
- The script checks for existing admin users before making changes
- The operation is atomic and will either complete fully or not at all

### Permission Prerequisites
- File system permissions must allow the web server to read `create_admin.php`
- Database user must have INSERT and UPDATE privileges on the `users` table

### Troubleshooting Reset Failures

#### Database Connection Error
- Verify Apache and MySQL services are running
- Check database credentials in `config/database.php`
- Confirm the `evita_hotel` database exists

#### Permission Denied
- Ensure proper file permissions on the project directory
- Verify database user privileges

#### Script Not Found
- Confirm the file is located at `admin/create_admin.php`
- Check file name spelling and case sensitivity

---

## Security Best Practices

### Production Deployment
1. **Disable Error Reporting**: Set `error_reporting(0)` and `ini_set('display_errors', 0)` in `config/config.php`
2. **Change Default Passwords**: Immediately change all default credentials after installation
3. **Remove Setup Scripts**: Delete `create_admin.php` and other setup scripts from production
4. **Use HTTPS**: Implement SSL/TLS encryption for all communications
5. **Regular Backups**: Schedule regular database backups
6. **Limit File Permissions**: Restrict write access to only necessary directories

### User Authentication
- Passwords are securely hashed using PHP's `password_hash()` function
- All database queries use prepared statements to prevent SQL injection
- User input is sanitized to prevent XSS attacks
- Session management is implemented with secure cookie handling

---

## Maintenance Procedures

### Database Backup
1. Access phpMyAdmin at http://localhost/phpmyadmin
2. Select the `evita_hotel` database
3. Click the "Export" tab
4. Choose export method and format
5. Click "Go" to download the backup

### Updating Room Inventory
1. Log in to the admin dashboard
2. Navigate to the Rooms section
3. Use the room management interface to add, edit, or remove rooms
4. Upload room images as needed

### Monitoring System Performance
- Use the admin dashboard analytics to monitor key metrics
- Track booking trends and revenue
- Review guest feedback and ratings

---

## Troubleshooting

### Common Issues

#### Database Connection Error
- Check that XAMPP MySQL service is running
- Verify database credentials in `config/database.php`
- Ensure the `evita_hotel` database exists

#### File Upload Issues
- Check directory permissions for `assets/uploads/`
- Verify PHP upload settings in `php.ini`
- Ensure file size does not exceed upload limits

#### Session Issues
- Clear browser cookies and cache
- Check PHP session configuration
- Verify session save path is writable

#### CSS/JS Not Loading
- Verify file paths in HTML templates
- Check Apache server is running
- Clear browser cache

#### Booking Availability Errors
- Confirm room availability status in the admin panel
- Check for conflicting bookings
- Verify date selection is valid

---

## Contribution Guidelines

This project is proprietary software developed for Evita Hotel. For inquiries about contributions or modifications, please contact the project maintainers.

---

## Project Structure

```
booking_hotel/
├── admin/                  # Admin panel pages
│   ├── dashboard.php      # Admin dashboard
│   ├── bookings.php       # Booking management
│   ├── rooms.php          # Room management
│   └── create_admin.php   # Admin credential reset
├── assets/                # Static assets
│   ├── css/              # Stylesheets
│   ├── js/               # JavaScript files
│   ├── images/           # Images
│   └── uploads/          # User uploads
├── auth/                  # Authentication pages
│   ├── login.php         # User login
│   ├── register.php      # User registration
│   └── logout.php        # Logout handler
├── config/                # Configuration files
│   ├── config.php        # Main configuration
│   └── database.php      # Database connection
├── database/              # Database files
│   └── evita_hotel.sql   # Database schema
├── user/                  # User account pages
│   ├── bookings.php      # User bookings
│   └── profile.php       # User profile
├── index.php             # Homepage
├── search.php            # Room search
├── booking.php           # Booking process
├── payment.php           # Payment processing
└── README.md             # This file
```

---

## Technical Stack

### Frontend
- HTML5
- CSS3
- JavaScript (ES6+)
- Bootstrap 5 (UI Framework)
- Font Awesome 6 (Icons)
- Chart.js (Analytics)
- AOS (Animation Library)

### Backend
- PHP 8.0+
- MySQL 8.0+
- Apache Web Server (XAMPP)

---

## License

This project is proprietary software developed for Evita Hotel. All rights reserved.

---

## Contact

For technical support or questions about the Evita Hotel Booking System:

- Email: support@evitahotel.com
- Phone: +233 302 123 456
- Address: Liberation Road, Accra, Ghana

---

## Version History

### Current Version
- Initial production release
- Complete booking system with admin panel
- Multiple payment method integrations
- Responsive design for all devices
