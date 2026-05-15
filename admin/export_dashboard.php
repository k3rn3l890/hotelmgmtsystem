<?php
require_once '../config/config.php';
requireAdmin();

// Set headers for CSV download
header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename=hotel-dashboard-export-' . date('Y-m-d') . '.csv');

// Create output stream
$output = fopen('php://output', 'w');

// Output CSV headers
fputcsv($output, [
    'Metric',
    'Value',
    'Change',
    'Period'
]);

// Get dashboard statistics
$total_bookings = safeQuery("SELECT COUNT(*) as count FROM bookings", 'count', 0);
$total_revenue = safeQuery("SELECT COALESCE(SUM(total_amount), 0) as revenue FROM bookings WHERE booking_status IN ('confirmed', 'checked_in', 'checked_out')", 'revenue', 0);
$total_guests = safeQuery("SELECT COUNT(*) as count FROM users WHERE user_type = 'guest'", 'count', 0);
$available_rooms = safeQuery("SELECT COUNT(*) as count FROM rooms WHERE is_available = 1 AND maintenance_status = 'available'", 'count', 0);

// Get current month data
$current_month = date('Y-m');
$current_month_revenue = safeQuery(
    "SELECT COALESCE(SUM(total_amount), 0) as revenue 
     FROM bookings 
     WHERE booking_status IN ('confirmed', 'checked_in', 'checked_out')
     AND DATE_FORMAT(booking_date, '%Y-%m') = '" . $current_month . "'", 
    'revenue', 
    0
);

// Get previous month data
$previous_month = date('Y-m', strtotime('-1 month'));
$previous_month_revenue = safeQuery(
    "SELECT COALESCE(SUM(total_amount), 0) as revenue 
     FROM bookings 
     WHERE booking_status IN ('confirmed', 'checked_in', 'checked_out')
     AND DATE_FORMAT(booking_date, '%Y-%m') = '" . $previous_month . "'", 
    'revenue', 
    0
);

// Calculate percentage change
$revenue_change = 0;
if ($previous_month_revenue > 0) {
    $revenue_change = (($current_month_revenue - $previous_month_revenue) / $previous_month_revenue) * 100;
}

// Add data rows
fputcsv($output, [
    'Total Bookings',
    number_format($total_bookings),
    '',
    'All Time'
]);

fputcsv($output, [
    'Total Revenue',
    'GHS ' . number_format($total_revenue, 2),
    '',
    'All Time'
]);

fputcsv($output, [
    'Current Month Revenue',
    'GHS ' . number_format($current_month_revenue, 2),
    number_format($revenue_change, 1) . '% ' . ($revenue_change >= 0 ? '↑' : '↓'),
    date('F Y')
]);

fputcsv($output, [
    'Total Guests',
    number_format($total_guests),
    '',
    'All Time'
]);

fputcsv($output, [
    'Available Rooms',
    number_format($available_rooms),
    '',
    'Current'
]);

// Add recent bookings section
fputcsv($output, ['']);
fputcsv($output, ['Recent Bookings']);
fputcsv($output, ['Booking ID', 'Guest Name', 'Check-in', 'Check-out', 'Status', 'Amount (GHS)']);

$recent_bookings = fetchAll("
    SELECT b.booking_id, b.check_in_date, b.check_out_date, b.booking_status, b.total_amount,
           CONCAT(u.first_name, ' ', u.last_name) as guest_name
    FROM bookings b
    JOIN users u ON b.user_id = u.user_id
    ORDER BY b.booking_date DESC
    LIMIT 10
");

foreach ($recent_bookings as $booking) {
    fputcsv($output, [
        $booking['booking_id'],
        $booking['guest_name'],
        $booking['check_in_date'],
        $booking['check_out_date'],
        ucfirst(str_replace('_', ' ', $booking['booking_status'])),
        number_format($booking['total_amount'], 2)
    ]);
}

// Close the output stream
fclose($output);
?>
