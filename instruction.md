# Hotel Booking System - Local Development Setup Guide

This guide will walk you through setting up the Hotel Booking System locally using XAMPP on Windows.

## Prerequisites

1. **XAMPP** - Download and install the latest version from [Apache Friends](https://www.apachefriends.org/)
2. **PHP 7.4 or higher** (included in XAMPP)
3. **MySQL 5.7 or higher** (included in XAMPP)
4. **Composer** (for PHP dependencies) - [Download here](https://getcomposer.org/download/)
5. **Git** (optional, for version control)

## Setup Instructions

### 1. Start XAMPP Services

1. Launch the XAMPP Control Panel
2. Start the `Apache` and `MySQL` services
3. Click on `Admin` next to MySQL to open phpMyAdmin in your browser

### 2. Create a New Database

1. In phpMyAdmin, click "New" in the left sidebar
2. Enter a database name ("evita_hotel")
3. Click "Create"
4. Import the database schema:
   - Click on the newly created database
   - Go to the "Import" tab
   - Click "Choose File" and select the SQL file from the `database` directory
   - Click "Go" to import the database

### 3. Configure the Application

1. Navigate to the project directory in XAMPP's htdocs folder:
   ```
   C:\xampp\htdocs\booking_hotel
   ```

2. Copy the example configuration file:
   ```
   copy config/config.example.php config/config.php
   ```

3. Edit the configuration file (`config/config.php`) with your database credentials:
   ```php
   define('DB_HOST', 'localhost');
   define('DB_USER', 'root');      // Default XAMPP MySQL username
   define('DB_PASS', '');         // Default XAMPP MySQL password (empty by default)
   define('DB_NAME', 'hotel_booking'); // Your database name
   ```

### 4. Set Up File Permissions

Ensure the following directories are writable by the web server:
- `uploads/`
- `assets/images/`
- Any other directories that store user-uploaded content

### 5. Install Dependencies (if any)

If the project uses Composer dependencies:
```
composer install
```

### 6. Access the Application

1. Open your web browser
2. Visit: `http://localhost/booking_hotel`

### 7. Admin Access

1. Access the admin panel at: `http://localhost/booking_hotel/admin`
2. Default admin credentials:
   - Username: admin@evitahotel.com
   - Password: admin123

### 8. Reset Admin Password

If you need to reset the admin password:

1. Access the admin creation/reset script in your browser:
   ```
   http://localhost/booking_hotel/admin/create_admin.php
   ```
2. This will automatically create or update the admin user with the following credentials:
   - Email: admin@evitahotel.com
   - Password: admin123
3. After logging in, immediately change the default password through the admin panel for security.

> **Security Note:** This script should be deleted or restricted after setting up the admin account in a production environment.

## Troubleshooting

1. **Page not found errors**
   - Ensure the `.htaccess` file exists in the root directory
   - Make sure `mod_rewrite` is enabled in Apache

2. **Database connection issues**
   - Verify your database credentials in `config/config.php`
   - Ensure MySQL service is running in XAMPP

3. **Permission denied errors**
   - Check that the web server has write permissions to the required directories

## Development

- The main application entry point is `index.php`
- Admin panel is located in the `admin/` directory
- Database migrations can be found in `database/`
- Frontend assets are in `assets/`

## Security Notes

- Change default admin credentials after first login
- Never commit sensitive information (passwords, API keys) to version control
- Keep your XAMPP installation updated
- For production, ensure to configure proper file permissions and .htaccess rules
