<?php
// Simple script to check recent PHP error logs
header('Content-Type: text/plain');

echo "=== PHP Error Log Check ===\n\n";

// Common log file locations
$log_locations = [
    ini_get('error_log'),
    '/xampp/apache/logs/error.log',
    '/var/log/apache2/error.log',
    '/var/log/php_errors.log',
    'C:/xampp/apache/logs/error.log',
    'C:/xampp/php/logs/php_error_log'
];

foreach ($log_locations as $log_file) {
    if ($log_file && file_exists($log_file)) {
        echo "Found log file: $log_file\n";
        echo "Last 20 lines:\n";
        echo "================\n";
        
        $lines = file($log_file);
        $recent_lines = array_slice($lines, -20);
        
        foreach ($recent_lines as $line) {
            if (strpos($line, 'toggle-maintenance') !== false || 
                strpos($line, 'Database error') !== false ||
                strpos($line, 'booking_hotel') !== false) {
                echo $line;
            }
        }
        echo "\n================\n\n";
        break;
    }
}

echo "PHP Error Reporting: " . (error_reporting() ? 'ON' : 'OFF') . "\n";
echo "Display Errors: " . (ini_get('display_errors') ? 'ON' : 'OFF') . "\n";
echo "Log Errors: " . (ini_get('log_errors') ? 'ON' : 'OFF') . "\n";
echo "Error Log Location: " . ini_get('error_log') . "\n";
?>
