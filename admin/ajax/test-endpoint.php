<?php
session_start();

// Set JSON header
header('Content-Type: application/json');

// Get all session variables for debugging
$session_debug = [];
foreach ($_SESSION as $key => $value) {
    // Don't expose sensitive data like passwords
    if (strpos(strtolower($key), 'password') === false) {
        $session_debug[$key] = $value;
    }
}

// Basic test endpoint to verify AJAX is working
echo json_encode([
    'success' => true,
    'message' => 'AJAX endpoint is working',
    'timestamp' => date('Y-m-d H:i:s'),
    'session_active' => isset($_SESSION['user_id']),
    'user_id' => $_SESSION['user_id'] ?? 'not_set',
    'user_type' => $_SESSION['user_type'] ?? 'not_set',
    'user_role' => $_SESSION['role'] ?? 'not_set',
    'user_role_alt' => $_SESSION['user_role'] ?? 'not_set',
    'session_debug' => $session_debug,
    'php_version' => PHP_VERSION,
    'server_info' => [
        'method' => $_SERVER['REQUEST_METHOD'],
        'user_agent' => $_SERVER['HTTP_USER_AGENT'] ?? 'unknown'
    ]
]);
?>
