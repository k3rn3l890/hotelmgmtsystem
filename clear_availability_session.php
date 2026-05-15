<?php
// Start session if not already started
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Clear the available dates from session
unset($_SESSION['available_dates']);

// Return success response
header('Content-Type: application/json');
echo json_encode(['status' => 'success']);
