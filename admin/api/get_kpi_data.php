<?php
require_once '../../config/config.php';
require_once '../../config/database.php';
requireAdmin();

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET');
header('Access-Control-Allow-Headers: Content-Type');

$response = [
    'success' => false,
    'message' => 'Failed to fetch KPI data',
    'data' => []
];

try {
    // Get period from query string (default to 'month' if not provided)
    $period = isset($_GET['period']) ? $_GET['period'] : 'month';
    $pdo = getDbConnection();
    
    // Calculate date ranges based on period
    $dateConditions = [];
    $params = [];
    
    switch ($period) {
        case 'week':
            $dateConditions[] = "DATE(booking_date) BETWEEN DATE_SUB(CURDATE(), INTERVAL 7 DAY) AND CURDATE()";
            $compareConditions = "DATE(booking_date) BETWEEN DATE_SUB(CURDATE(), INTERVAL 14 DAY) AND DATE_SUB(CURDATE(), INTERVAL 7 DAY)";
            break;
        case 'year':
            $dateConditions[] = "YEAR(booking_date) = YEAR(CURDATE())";
            $compareConditions = "YEAR(booking_date) = YEAR(DATE_SUB(CURDATE(), INTERVAL 1 YEAR))";
            break;
        case 'month':
        default:
            $dateConditions[] = "DATE(booking_date) BETWEEN DATE_FORMAT(CURDATE() ,'%Y-%m-01') AND CURDATE()";
            $compareConditions = "DATE(booking_date) BETWEEN DATE_FORMAT(DATE_SUB(CURDATE(), INTERVAL 1 MONTH), '%Y-%m-01') AND 
                                LAST_DAY(DATE_SUB(CURDATE(), INTERVAL 1 MONTH))";
            break;
    }
    
    // Get current period data
    $currentPeriodQuery = "
        SELECT 
            COUNT(*) as total_bookings,
            SUM(CASE WHEN booking_status IN ('confirmed', 'checked_in', 'checked_out') THEN total_amount ELSE 0 END) as total_revenue,
            COUNT(DISTINCT user_id) as unique_guests,
            AVG(CASE WHEN booking_status IN ('confirmed', 'checked_in', 'checked_out') THEN total_amount ELSE NULL END) as avg_booking_value,
            (SELECT COUNT(*) FROM rooms WHERE is_available = 1) as total_available_rooms,
            (SELECT COUNT(*) FROM rooms) as total_rooms
        FROM bookings
        WHERE " . implode(' AND ', $dateConditions);
    
    $stmt = $pdo->prepare($currentPeriodQuery);
    $stmt->execute($params);
    $currentData = $stmt->fetch(PDO::FETCH_ASSOC);
    
    // Get previous period data for comparison
    $previousPeriodQuery = "
        SELECT 
            COUNT(*) as total_bookings,
            SUM(CASE WHEN booking_status IN ('confirmed', 'checked_in', 'checked_out') THEN total_amount ELSE 0 END) as total_revenue,
            AVG(CASE WHEN booking_status IN ('confirmed', 'checked_in', 'checked_out') THEN total_amount ELSE NULL END) as avg_booking_value
        FROM bookings
        WHERE $compareConditions";
    
    $stmt = $pdo->prepare($previousPeriodQuery);
    $stmt->execute();
    $previousData = $stmt->fetch(PDO::FETCH_ASSOC);
    
    // Calculate KPIs
    $totalRooms = $currentData['total_rooms'] ?? 0;
    $availableRooms = $currentData['total_available_rooms'] ?? 0;
    $occupiedRooms = $totalRooms - $availableRooms;
    
    // Calculate percentages and changes
    $occupancyRate = $totalRooms > 0 ? ($occupiedRooms / $totalRooms) * 100 : 0;
    $adr = ($currentData['total_bookings'] > 0) ? 
        $currentData['total_revenue'] / $currentData['total_bookings'] : 0;
    $revpar = $totalRooms > 0 ? $currentData['total_revenue'] / $totalRooms : 0;
    
    // Calculate changes from previous period
    $revenueChange = $previousData && $previousData['total_revenue'] > 0 ? 
        (($currentData['total_revenue'] - $previousData['total_revenue']) / $previousData['total_revenue']) * 100 : 0;
    $bookingChange = $previousData && $previousData['total_bookings'] > 0 ? 
        (($currentData['total_bookings'] - $previousData['total_bookings']) / $previousData['total_bookings']) * 100 : 0;
    $avgBookingChange = $previousData && $previousData['avg_booking_value'] > 0 ? 
        (($currentData['avg_booking_value'] - $previousData['avg_booking_value']) / $previousData['avg_booking_value']) * 100 : 0;
    
    // Prepare response
    $response['success'] = true;
    $response['message'] = 'KPI data retrieved successfully';
    $response['data'] = [
        'revenue' => [
            'value' => $currentData['total_revenue'] ?? 0,
            'change' => round($revenueChange, 1),
            'is_positive' => $revenueChange >= 0
        ],
        'bookings' => [
            'value' => $currentData['total_bookings'] ?? 0,
            'change' => round($bookingChange, 1),
            'is_positive' => $bookingChange >= 0
        ],
        'adr' => [
            'value' => $adr,
            'change' => round($avgBookingChange, 1),
            'is_positive' => $avgBookingChange >= 0
        ],
        'revpar' => [
            'value' => $revpar,
            'change' => round($revenueChange, 1), // Same as revenue change for simplicity
            'is_positive' => $revenueChange >= 0
        ],
        'occupancy' => [
            'value' => $occupancyRate,
            'change' => 0, // Would need historical data for accurate change
            'is_positive' => true // Assuming occupancy is good
        ],
        'guests' => [
            'value' => $currentData['unique_guests'] ?? 0,
            'change' => 0, // Would need historical data for accurate change
            'is_positive' => true // Assuming more guests is good
        ]
    ];
    
} catch (Exception $e) {
    http_response_code(500);
    $response['message'] = 'Error: ' . $e->getMessage();
}

echo json_encode($response);
?>
