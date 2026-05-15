<?php
/**
 * Bookings Redirect Page
 *
 * This file redirects users to the correct bookings page location
 * to maintain backward compatibility and handle direct URL access.
 */

// Start session and include necessary files
session_start();
require_once 'config/config.php';

// Check if user is logged in
if (!isLoggedIn()) {
    // Redirect to login page if not logged in
    header('Location: auth/login.php?redirect=' . urlencode('user/bookings.php'));
    exit();
}

// Check if user is admin
if (isAdmin()) {
    // Redirect admin users to admin bookings page
    header('Location: admin/bookings.php');
    exit();
} else {
    // Redirect regular users to user bookings page
    header('Location: user/bookings.php');
    exit();
}
?>
