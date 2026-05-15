<?php
/**
 * Main Configuration File for Evita Hotel Booking System
 */

// Start session if not already started
if (session_status() == PHP_SESSION_NONE) {
    session_start();
}

// Error reporting (disable in production)
error_reporting(E_ALL);
ini_set('display_errors', 1);

// Site configuration
define('SITE_URL', 'http://localhost/booking_hotel');
define('SITE_NAME', 'Evita Hotel');
define('SITE_DESCRIPTION', 'Premium Hotel Booking Experience in Ghana');

// File paths
define('ROOT_PATH', dirname(dirname(__FILE__)));
define('UPLOAD_PATH', ROOT_PATH . '/assets/uploads/');
define('ROOM_IMAGES_PATH', UPLOAD_PATH . 'rooms/');
define('PROFILE_IMAGES_PATH', UPLOAD_PATH . 'profiles/');

// Database configuration
require_once ROOT_PATH . '/config/database.php';

// Utility functions
function redirect($url) {
    header("Location: " . SITE_URL . "/" . ltrim($url, '/'));
    exit();
}

function isLoggedIn() {
    return isset($_SESSION['user_id']);
}

function isAdmin() {
    return isset($_SESSION['user_type']) && $_SESSION['user_type'] === 'admin';
}

function requireLogin() {
    if (!isLoggedIn()) {
        redirect('auth/login.php');
    }
}

function requireAdmin() {
    if (!isAdmin()) {
        redirect('index.php');
    }
}

function sanitizeInput($data) {
    $data = trim($data);
    $data = stripslashes($data);
    $data = htmlspecialchars($data);
    return $data;
}

function generateConfirmationCode() {
    return 'EH' . strtoupper(substr(uniqid(), -8));
}

/**
 * Format a number as Ghanaian Cedis (GHS)
 * @param float $amount The amount to format
 * @return string Formatted currency string (e.g., "GH₵ 1,234.56")
 */
function formatCurrency($amount) {
    // Ensure the amount is a valid number
    $amount = (float) $amount;
    // Format with thousands separator and 2 decimal places
    return 'GH₵ ' . number_format($amount, 2, '.', ',');
}

function calculateNights($checkin, $checkout) {
    $checkin_date = new DateTime($checkin);
    $checkout_date = new DateTime($checkout);
    $interval = $checkin_date->diff($checkout_date);
    return $interval->days;
}

// Payment gateway configuration
define('PAYSTACK_PUBLIC_KEY', 'pk_test_your_paystack_public_key');
define('PAYSTACK_SECRET_KEY', 'sk_test_your_paystack_secret_key');

// Email configuration
define('SMTP_HOST', 'smtp.gmail.com');
define('SMTP_PORT', 587);
define('SMTP_USERNAME', 'your_email@gmail.com');
define('SMTP_PASSWORD', 'your_app_password');

// Google Maps API
define('GOOGLE_MAPS_API_KEY', 'your_google_maps_api_key');

// Hotel location
define('HOTEL_LATITUDE', '5.6037');
define('HOTEL_LONGITUDE', '-0.1870');
define('HOTEL_ADDRESS', 'Accra, Ghana');

// File upload settings
define('MAX_FILE_SIZE', 5 * 1024 * 1024); // 5MB
define('ALLOWED_IMAGE_TYPES', ['jpg', 'jpeg', 'png', 'gif']);

// Create upload directories if they don't exist
if (!file_exists(UPLOAD_PATH)) {
    mkdir(UPLOAD_PATH, 0755, true);
}
if (!file_exists(ROOM_IMAGES_PATH)) {
    mkdir(ROOM_IMAGES_PATH, 0755, true);
}
if (!file_exists(PROFILE_IMAGES_PATH)) {
    mkdir(PROFILE_IMAGES_PATH, 0755, true);
}

/**
 * Get admin notifications
 */
function getAdminNotifications($limit = 10) {
    try {
        $sql = "SELECT n.*, u.first_name, u.last_name 
                FROM notifications n 
                LEFT JOIN users u ON n.user_id = u.user_id 
                WHERE n.admin_notification = 1 
                ORDER BY n.created_at DESC 
                LIMIT ?";

        return fetchAll($sql, [$limit]);
    } catch (Exception $e) {
        // Return empty array if there's a database error
        return [];
    }
}

/**
 * Get admin messages
 */
function getAdminMessages($limit = 10) {
    try {
        $sql = "
            SELECT
                'guest_inquiry' as type,
                CONCAT(u.first_name, ' ', u.last_name) as sender_name,
                u.email as sender_email,
                'Guest inquiry about booking' as subject,
                CONCAT('Inquiry about Room ', r.room_number, ' for ', DATE_FORMAT(b.check_in_date, '%M %d')) as message,
                b.booking_date as created_at,
                b.booking_id as reference_id,
                CASE
                    WHEN b.booking_status = 'pending' THEN 0
                    ELSE 1
                END as is_read
            FROM bookings b
            JOIN users u ON b.user_id = u.user_id
            JOIN rooms r ON b.room_id = r.room_id
            WHERE b.booking_date >= DATE_SUB(NOW(), INTERVAL 5 DAY)
            ORDER BY b.booking_date DESC
            LIMIT ?
        ";

        return fetchAll($sql, [$limit]);
    } catch (Exception $e) {
        // Return empty array if there's a database error
        return [];
    }
}

/**
 * Get notification count
 */
function getNotificationCount() {
    try {
        $sql = "SELECT COUNT(*) as count FROM notifications 
                WHERE admin_notification = 1 AND is_read = 0";

        $result = fetchOne($sql);
        return $result ? $result['count'] : 0;
    } catch (Exception $e) {
        return 0;
    }
}

/**
 * Get message count
 */
function getMessageCount() {
    try {
        $sql = "
            SELECT COUNT(*) as count FROM bookings
            WHERE booking_date >= DATE_SUB(NOW(), INTERVAL 5 DAY)
        ";

        $result = fetchOne($sql);
        return $result ? $result['count'] : 0;
    } catch (Exception $e) {
        return 0;
    }
}

/**
 * Time ago helper function
 */
function timeAgo($timestamp) {
    $datetime = new DateTime($timestamp);
    $now = new DateTime();
    $interval = $now->diff($datetime);
    
    if ($interval->y >= 1) return $interval->y . ' year' . ($interval->y > 1 ? 's' : '') . ' ago';
    if ($interval->m >= 1) return $interval->m . ' month' . ($interval->m > 1 ? 's' : '') . ' ago';
    if ($interval->d >= 1) return $interval->d . ' day' . ($interval->d > 1 ? 's' : '') . ' ago';
    if ($interval->h >= 1) return $interval->h . ' hour' . ($interval->h > 1 ? 's' : '') . ' ago';
    if ($interval->i >= 1) return $interval->i . ' minute' . ($interval->i > 1 ? 's' : '') . ' ago';
    return 'just now';
}

/**
 * Check if system has real data
 */
function hasRealData() {
    $bookings = fetchOne("SELECT COUNT(*) as count FROM bookings")['count'];
    $users = fetchOne("SELECT COUNT(*) as count FROM users WHERE user_type = 'guest'")['count'];
    return $bookings > 0 || $users > 0;
}

/**
 * Get real data summary for admin
 */
function getRealDataSummary() {
    return [
        'bookings' => fetchOne("SELECT COUNT(*) as count FROM bookings")['count'],
        'confirmed_bookings' => fetchOne("SELECT COUNT(*) as count FROM bookings WHERE booking_status IN ('confirmed', 'checked_in', 'checked_out')")['count'],
        'pending_bookings' => fetchOne("SELECT COUNT(*) as count FROM bookings WHERE booking_status = 'pending'")['count'],
        'guests' => fetchOne("SELECT COUNT(*) as count FROM users WHERE user_type = 'guest'")['count'],
        'reviews' => fetchOne("SELECT COUNT(*) as count FROM reviews")['count'],
        'payments' => fetchOne("SELECT COUNT(*) as count FROM payments")['count'],
        'revenue' => fetchOne("SELECT COALESCE(SUM(total_amount), 0) as total FROM bookings WHERE booking_status IN ('confirmed', 'checked_in', 'checked_out')")['total'],
        'rooms' => fetchOne("SELECT COUNT(*) as count FROM rooms")['count'],
        'available_rooms' => fetchOne("SELECT COUNT(*) as count FROM rooms WHERE is_available = 1 AND maintenance_status = 'available'")['count']
    ];
}

/**
 * Validate if data is real (not sample/test data)
 */
function isRealData($data, $field = 'email') {
    if (!$data || !isset($data[$field])) return true;

    $testPatterns = ['sample', 'test', 'demo', 'example', 'fake', 'mock'];
    $value = strtolower($data[$field]);

    foreach ($testPatterns as $pattern) {
        if (strpos($value, $pattern) !== false) {
            return false;
        }
    }

    return true;
}

/**
 * Mark notification as read
 */
function markNotificationAsRead($type, $id) {
    try {
        // For now, we'll mark bookings as read by updating their status
        // In a full implementation, you'd have a separate notifications table
        if ($type === 'booking') {
            $sql = "UPDATE bookings SET booking_status = 'confirmed' WHERE booking_id = ? AND booking_status = 'pending'";
            return executeQuery($sql, [$id]);
        }
        return true;
    } catch (Exception $e) {
        return false;
    }
}
?>
