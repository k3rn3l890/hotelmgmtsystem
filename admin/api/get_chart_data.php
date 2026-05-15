<?php
// Set error reporting for development
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

// Start session if not already started
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Set JSON content type
header('Content-Type: application/json');

// Check if user is logged in and has admin privileges
if (!isset($_SESSION['user_id']) || $_SESSION['user_type'] !== 'admin') {
    http_response_code(403);
    die(json_encode(['success' => false, 'message' => 'Unauthorized access']));
}

// Include database connection
require_once(__DIR__ . '/../../config/database.php');

// Initialize database connection
try {
    $pdo = getDbConnection();
    if (!$pdo) {
        throw new PDOException('Failed to establish database connection');
    }
} catch (PDOException $e) {
    error_log("Database connection error: " . $e->getMessage());
    die(json_encode(['success' => false, 'message' => 'Database connection failed']));
}

// Get chart type and parameters
$chartType = $_GET['type'] ?? 'revenue';
$dateRange = $_GET['range'] ?? 'month';

// Calculate date range
$endDate = new DateTime();
$startDate = clone $endDate;

switch ($dateRange) {
    case 'week':
        $startDate->modify('-1 week');
        $interval = '1 day';
        $format = 'M j';
        break;
    case 'month':
        $startDate->modify('-1 month');
        $interval = '1 day';
        $format = 'M j';
        break;
    case 'quarter':
        $startDate->modify('-3 months');
        $interval = '1 week';
        $format = 'M j';
        break;
    case 'year':
        $startDate->modify('-1 year');
        $interval = '1 month';
        $format = 'M Y';
        break;
    default:
        $startDate->modify('-1 month');
        $interval = '1 day';
        $format = 'M j';
}

try {
    $response = [
        'success' => true,
        'data' => [],
        'labels' => [],
        'meta' => [
            'chart_type' => $chartType,
            'date_range' => $dateRange,
            'start_date' => $startDate->format('Y-m-d'),
            'end_date' => $endDate->format('Y-m-d')
        ]
    ];

    // Generate date labels for the x-axis
    $period = new DatePeriod(
        $startDate,
        new DateInterval('P' . substr($interval, 2)),
        $endDate
    );

    $dateLabels = [];
    foreach ($period as $date) {
        $dateLabels[$date->format('Y-m-d')] = [
            'label' => $date->format($format),
            'value' => 0
        ];
    }
    $dateLabels[$endDate->format('Y-m-d')] = [
        'label' => $endDate->format($format),
        'value' => 0
    ];

    // Build and execute the appropriate query based on chart type
    switch ($chartType) {
        case 'revenue':
            $query = "
                SELECT 
                    DATE(b.booking_date) as date,
                    SUM(b.total_amount) as total_revenue
                FROM bookings b
                WHERE b.booking_date BETWEEN ? AND ?
                AND b.payment_status = 'completed'
                GROUP BY DATE(b.booking_date)
                ORDER BY date ASC
            ";
            $stmt = $pdo->prepare($query);
            $stmt->execute([$startDate->format('Y-m-d'), $endDate->format('Y-m-d')]);
            $results = $stmt->fetchAll(PDO::FETCH_ASSOC);

            // Process results
            foreach ($results as $row) {
                $date = $row['date'];
                if (isset($dateLabels[$date])) {
                    $dateLabels[$date]['value'] = (float)$row['total_revenue'];
                }
            }
            break;

        case 'occupancy':
            $query = "
                SELECT 
                    DATE(b.check_in_date) as date,
                    COUNT(DISTINCT b.booking_id) as booking_count,
                    (SELECT COUNT(*) FROM rooms WHERE status = 'active') as total_rooms
                FROM bookings b
                WHERE b.check_in_date <= ? 
                AND b.check_out_date >= ?
                AND b.status = 'confirmed'
                GROUP BY DATE(b.check_in_date)
                ORDER BY date ASC
            ";
            $stmt = $pdo->prepare($query);
            $stmt->execute([$endDate->format('Y-m-d'), $startDate->format('Y-m-d')]);
            $results = $stmt->fetchAll(PDO::FETCH_ASSOC);

            // Process results
            foreach ($results as $row) {
                $date = $row['date'];
                $occupancyRate = $row['total_rooms'] > 0 
                    ? ($row['booking_count'] / $row['total_rooms']) * 100 
                    : 0;
                
                if (isset($dateLabels[$date])) {
                    $dateLabels[$date]['value'] = round($occupancyRate, 2);
                }
            }
            break;

        case 'forecast':
            // This is a simplified forecast - in a real app, you'd use a proper forecasting algorithm
            $query = "
                SELECT 
                    DATE(b.booking_date) as date,
                    SUM(b.total_amount) as total_revenue
                FROM bookings b
                WHERE b.booking_date BETWEEN DATE_SUB(?, INTERVAL 6 MONTH) AND ?
                AND b.payment_status = 'completed'
                GROUP BY DATE(b.booking_date)
                ORDER BY date ASC
            ";
            $sixMonthsAgo = (clone $startDate)->modify('-6 months');
            $stmt = $pdo->prepare($query);
            $stmt->execute([$sixMonthsAgo->format('Y-m-d'), $endDate->format('Y-m-d')]);
            $results = $stmt->fetchAll(PDO::FETCH_ASSOC);

            // Simple moving average for forecast
            $windowSize = 7; // 7-day moving average
            $values = [];
            
            foreach ($results as $row) {
                $values[] = (float)$row['total_revenue'];
            }
            
            // Calculate moving average if we have enough data
            $forecastValue = 0;
            if (count($values) >= $windowSize) {
                $recentValues = array_slice($values, -$windowSize);
                $forecastValue = array_sum($recentValues) / count($recentValues);
            } elseif (!empty($values)) {
                $forecastValue = array_sum($values) / count($values);
            }
            
            // Apply some random variation to the forecast
            $variation = 1 + (mt_rand(-10, 10) / 100); // ±10% variation
            $forecastValue = $forecastValue * $variation;
            
            // Apply forecast to future dates
            $currentDate = clone $startDate;
            $today = new DateTime();
            
            while ($currentDate <= $endDate) {
                $dateStr = $currentDate->format('Y-m-d');
                if ($currentDate > $today && isset($dateLabels[$dateStr])) {
                    // Add some trend to the forecast
                    $trend = 1 + ($currentDate->diff($today)->days * 0.005); // 0.5% daily growth
                    $dateLabels[$dateStr]['value'] = round($forecastValue * $trend, 2);
                }
                $currentDate->modify('+1 day');
            }
            break;
    }

    // Prepare the final response
    $labels = [];
    $data = [];
    
    foreach ($dateLabels as $date => $info) {
        $labels[] = $info['label'];
        $data[] = $info['value'];
    }
    
    $response['labels'] = $labels;
    $response['data'] = $data;
    
    echo json_encode($response);
    
} catch (Exception $e) {
    // Log the error
    error_log("Chart Data Error: " . $e->getMessage());
    
    // Return error response
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'An error occurred while fetching chart data.',
        'error' => $e->getMessage()
    ]);
}
?>
