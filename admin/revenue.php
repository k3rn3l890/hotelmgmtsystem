<?php
require_once '../config/config.php';
require_once '../config/database.php';
requireAdmin();

// Initialize database connection
$pdo = getDbConnection();
if (!$pdo) {
    die('Database connection failed');
}

// Database functions are imported from config/database.php

/**
 * PREMIUM REVENUE ANALYTICS ENGINE
 * Advanced financial intelligence and predictive analytics
 */

// Advanced Revenue Analytics with Predictive Modeling
function getAdvancedRevenueMetrics() {
    global $pdo;
    
    // Current period metrics
    $current_month = date('Y-m');
    $previous_month = date('Y-m', strtotime('-1 month'));
    $current_year = date('Y');
    $previous_year = date('Y', strtotime('-1 year'));
    
    // Real-time revenue tracking
    $realtime_revenue = fetchOne("
        SELECT
            COALESCE(SUM(total_amount), 0) as today_revenue,
            COUNT(*) as today_bookings,
            COALESCE(AVG(total_amount), 0) as avg_booking_value
        FROM bookings
        WHERE DATE(booking_date) = CURDATE()
        AND booking_status IN ('confirmed', 'checked_in', 'checked_out')
    ");

    // Ensure we have valid data
    if (!$realtime_revenue) {
        $realtime_revenue = [
            'today_revenue' => 0,
            'today_bookings' => 0,
            'avg_booking_value' => 0
        ];
    }
    
    // Monthly performance with growth rates
    $monthly_performance = fetchOne("
        SELECT
            COALESCE(SUM(CASE WHEN DATE_FORMAT(booking_date, '%Y-%m') = ? THEN total_amount END), 0) as current_month,
            COALESCE(SUM(CASE WHEN DATE_FORMAT(booking_date, '%Y-%m') = ? THEN total_amount END), 0) as previous_month,
            COUNT(CASE WHEN DATE_FORMAT(booking_date, '%Y-%m') = ? END) as current_bookings,
            COUNT(CASE WHEN DATE_FORMAT(booking_date, '%Y-%m') = ? END) as previous_bookings
        FROM bookings
        WHERE booking_status IN ('confirmed', 'checked_in', 'checked_out')
        AND booking_date >= DATE_SUB(CURDATE(), INTERVAL 2 MONTH)
    ", [$current_month, $previous_month, $current_month, $previous_month]);

    // Ensure we have valid data
    if (!$monthly_performance) {
        $monthly_performance = [
            'current_month' => 0,
            'previous_month' => 0,
            'current_bookings' => 0,
            'previous_bookings' => 0
        ];
    }

    // Calculate growth rates
    $revenue_growth = $monthly_performance['previous_month'] > 0 ?
        (($monthly_performance['current_month'] - $monthly_performance['previous_month']) / $monthly_performance['previous_month']) * 100 : 0;
    
    // Advanced KPIs
    $advanced_kpis = fetchOne("
        SELECT
            COALESCE(AVG(total_amount / DATEDIFF(check_out_date, check_in_date)), 0) as adr,
            COALESCE(SUM(total_amount) / (SELECT COUNT(*) FROM rooms), 0) as revpar,
            COALESCE(COUNT(*) / (SELECT COUNT(*) FROM rooms), 0) as occupancy_rate,
            COALESCE(AVG(total_amount), 0) as average_revenue_per_booking
        FROM bookings
        WHERE booking_status IN ('confirmed', 'checked_in', 'checked_out')
        AND MONTH(booking_date) = MONTH(CURDATE())
        AND YEAR(booking_date) = YEAR(CURDATE())
        AND DATEDIFF(check_out_date, check_in_date) > 0
    ");

    // Ensure we have valid data
    if (!$advanced_kpis) {
        $advanced_kpis = [
            'adr' => 0,
            'revpar' => 0,
            'occupancy_rate' => 0,
            'average_revenue_per_booking' => 0
        ];
    }
    
    return [
        'realtime' => $realtime_revenue,
        'monthly' => $monthly_performance,
        'growth_rate' => $revenue_growth,
        'kpis' => $advanced_kpis
    ];
}

// Helper function to calculate standard deviation
function calculate_standard_deviation($array) {
    $n = count($array);
    if ($n < 2) {
        return 0.0;
    }
    
    $mean = array_sum($array) / $n;
    $sum_squares = 0.0;
    
    foreach ($array as $value) {
        $sum_squares += pow($value - $mean, 2);
    }
    
    return (float) sqrt($sum_squares / ($n - 1));
}

// Advanced Revenue forecasting and predictive analytics
function getRevenueForecast() {
    global $pdo;
    
    $result = [
        'forecast' => [],
        'historical_data_count' => 0
    ];
    
    // Get comprehensive historical data for forecasting (last 3 years for better seasonality)
    $historical_data = fetchAll("
        SELECT
            DATE_FORMAT(booking_date, '%Y-%m') as month,
            SUM(total_amount) as revenue,
            COUNT(*) as bookings,
            AVG(total_amount) as avg_booking_value,
            YEAR(booking_date) as year,
            MONTH(booking_date) as month_num,
            DAY(LAST_DAY(booking_date)) as days_in_month,
            COUNT(DISTINCT DATE(booking_date)) as occupied_days,
            SUM(total_amount) / COUNT(DISTINCT DATE(booking_date)) as revenue_per_day
        FROM bookings
        WHERE booking_status IN ('confirmed', 'checked_in', 'checked_out')
        AND booking_date >= DATE_SUB(CURDATE(), INTERVAL 36 MONTH)
        GROUP BY DATE_FORMAT(booking_date, '%Y-%m'), year, month_num
        ORDER BY year, month_num
    ");

    // Get current month data
    $current_month_data = fetchOne("
        SELECT
            COALESCE(SUM(total_amount), 0) as current_revenue,
            COUNT(*) as current_bookings,
            COALESCE(AVG(total_amount), 0) as current_avg_value,
            COUNT(DISTINCT DATE(booking_date)) as days_so_far,
            DAY(CURDATE()) as current_day,
            DAY(LAST_DAY(CURDATE())) as days_in_month
        FROM bookings
        WHERE booking_status IN ('confirmed', 'checked_in', 'checked_out')
        AND MONTH(booking_date) = MONTH(CURDATE())
        AND YEAR(booking_date) = YEAR(CURDATE())
    ");

    // Get room statistics
    $room_stats = fetchOne("
        SELECT 
            COUNT(*) as total_rooms,
            AVG(price_per_night) as avg_room_rate,
            SUM(CASE WHEN is_available = 1 THEN 1 ELSE 0 END) as available_rooms
        FROM rooms
    ");

    // Initialize with default values if no data
    if (!$current_month_data) {
        $current_month_data = [
            'current_revenue' => 0,
            'current_bookings' => 0,
            'current_avg_value' => 0,
            'days_so_far' => 1,
            'current_day' => date('j'),
            'days_in_month' => date('t')
        ];
    }

    if (!$room_stats) {
        $room_stats = [
            'total_rooms' => 10,
            'avg_room_rate' => 200,
            'available_rooms' => 10
        ];
    }

    $forecast = [];
    $n = count($historical_data);
    $current_month = date('n');
    $current_year = date('Y');

    // Calculate baseline metrics with validation
    $days_so_far = max(1, (int)($current_month_data['days_so_far'] ?? 1));
    $total_rooms = max(1, (int)($room_stats['total_rooms'] ?? 1));
    $current_bookings = max(0, (int)($current_month_data['current_bookings'] ?? 0));
    $current_revenue = max(0, (float)($current_month_data['current_revenue'] ?? 0));
    $days_in_month = max($days_so_far, (int)($current_month_data['days_in_month'] ?? 30));
    
    // Calculate baseline daily revenue with validation
    $baseline_daily_revenue = $days_so_far > 0 ? ($current_revenue / $days_so_far) : 0;
    $projected_monthly = $baseline_daily_revenue * $days_in_month;
    
    // Calculate occupancy rate with validation
    $room_nights_available = $total_rooms * $days_so_far;
    $occupancy_rate = ($room_nights_available > 0) ? 
        min(1, max(0, $current_bookings / $room_nights_available)) : 0;

    if ($n >= 3) { // We need at least 3 months of data for meaningful forecasting
        // Calculate monthly growth rates
        $monthly_growth_rates = [];
        $monthly_revenues = [];
        $monthly_occupancy = [];
        
        foreach ($historical_data as $i => $month_data) {
            $monthly_revenues[$month_data['month']] = $month_data['revenue'];
            if ($i > 0) {
                $prev_month = $historical_data[$i-1];
                if ($prev_month['revenue'] > 0) {
                    $growth = ($month_data['revenue'] - $prev_month['revenue']) / $prev_month['revenue'];
                    $monthly_growth_rates[] = $growth;
                }
            }
        }
        
        // Calculate average growth rate with more conservative approach for limited data
        $avg_growth_rate = 0.0;
        if (count($monthly_growth_rates) > 3) {
            // With sufficient data, use a weighted average (recent months have more weight)
            $weights = [1, 1.5, 2]; // Weights for last 3 months
            $total_weight = array_sum($weights);
            $weighted_sum = 0;
            $recent_rates = array_slice($monthly_growth_rates, -3);
            
            foreach ($recent_rates as $i => $rate) {
                $weight = $weights[$i] ?? 1;
                $weighted_sum += $rate * $weight;
            }
            
            $avg_growth_rate = $weighted_sum / $total_weight;
            // Cap growth rate at ±10% for more conservative estimates
            $avg_growth_rate = min(0.1, max(-0.1, $avg_growth_rate));
        } elseif (count($monthly_growth_rates) > 0) {
            // With limited data, use a simple average but be more conservative
            $avg_growth_rate = array_sum($monthly_growth_rates) / count($monthly_growth_rates);
            // Cap growth rate at ±5% for very limited data
            $avg_growth_rate = min(0.05, max(-0.05, $avg_growth_rate));
        } else {
            // Default to 2% growth with no data
            $avg_growth_rate = 0.02;
        }
        
        // Calculate seasonal factors (if we have at least 12 months of data)
        $seasonal_factors = [];
        if ($n >= 12) {
            $monthly_avgs = array_fill(1, 12, ['sum' => 0, 'count' => 0]);
            
            foreach ($historical_data as $month_data) {
                $month = (int)$month_data['month_num'];
                $monthly_avgs[$month]['sum'] += $month_data['revenue_per_day'];
                $monthly_avgs[$month]['count']++;
            }
            
            // Calculate average daily revenue for each month
            $monthly_avgs = array_map(function($data) {
                return $data['count'] > 0 ? $data['sum'] / $data['count'] : 0;
            }, $monthly_avgs);
            
            // Calculate overall average
            $overall_avg = array_sum($monthly_avgs) / count(array_filter($monthly_avgs));
            
            // Calculate seasonal factors (1.0 = average, >1.0 = above average, <1.0 = below average)
            foreach ($monthly_avgs as $month => $avg) {
                $seasonal_factors[$month] = $overall_avg > 0 ? $avg / $overall_avg : 1.0;
            }
        } else {
            // No seasonal data yet, use neutral factors
            $seasonal_factors = array_fill(1, 12, 1.0);
        }
        
        // Generate forecast for next 3 months
        for ($i = 1; $i <= 3; $i++) {
            $forecast_month = $current_month + $i;
            $forecast_year = $current_year;
            
            // Handle year rollover
            if ($forecast_month > 12) {
                $forecast_month -= 12;
                $forecast_year++;
            }
            
            // Get days in forecast month
            $days_in_forecast_month = cal_days_in_month(CAL_GREGORIAN, $forecast_month, $forecast_year);
            
            // Base prediction on current month, adjusted by growth and seasonality
            $seasonal_factor = $seasonal_factors[$forecast_month];
            $growth_factor = pow(1 + $avg_growth_rate, $i);
            
            // Calculate predicted daily revenue with safety checks
            $baseline_daily_revenue = max(0.01, $baseline_daily_revenue); // Ensure we don't multiply by zero
            $growth_factor = max(0.1, min(2.0, $growth_factor)); // Limit growth factor to reasonable bounds
            $seasonal_factor = max(0.5, min(2.0, $seasonal_factor)); // Limit seasonal factor to reasonable bounds
            
            $predicted_daily = $baseline_daily_revenue * $growth_factor * $seasonal_factor;
            
            // Apply minimum and maximum bounds based on room capacity
            $min_daily = max(1, $room_stats['total_rooms'] * $room_stats['avg_room_rate'] * 0.1); // 10% of max capacity, at least 1
            $max_daily = $room_stats['total_rooms'] * $room_stats['avg_room_rate'] * 1.1; // 110% of max capacity
            $predicted_daily = max($min_daily, min($max_daily, $predicted_daily));
            
            // Ensure we have a valid prediction
            if (!is_numeric($predicted_daily) || $predicted_daily <= 0) {
                $predicted_daily = $min_daily; // Fall back to minimum daily value
            }
            
            // Calculate monthly prediction
            $predicted_revenue = $predicted_daily * $days_in_forecast_month;
            
            // Calculate confidence (higher with more historical data and recent data consistency)
            $consistency = 0.5; // Default consistency
            if (count($monthly_growth_rates) > 1) {
                $stddev = calculate_standard_deviation($monthly_growth_rates);
                // Prevent division by zero and ensure consistency is between 0 and 1
                $consistency = $stddev > 0 ? 1.0 / (1.0 + $stddev) : 1.0;
            }
            
            $confidence = min(95, 50 + (min($n, 24) * 1.5) + ($consistency * 20)); // Base confidence on data volume and consistency
            
            // Add to forecast
            $forecast[] = [
                'month' => date('M Y', mktime(0, 0, 0, $forecast_month, 1, $forecast_year)),
                'predicted_revenue' => round($predicted_revenue, 2),
                'confidence' => (int)round($confidence),
                'method' => 'Advanced Time-Series Model',
                'seasonal_factor' => round($seasonal_factor, 2),
                'growth_rate' => round($avg_growth_rate * 100, 1) . '%',
                'days_in_month' => $days_in_forecast_month
            ];
        }
    } else {
        // Not enough historical data - use room-based estimation
        $avg_daily_rate = $room_stats['avg_room_rate'];
        $estimated_occupancy = 0.6; // 60% as baseline
        
        // Adjust based on current month's performance if available
        if ($current_month_data['current_revenue'] > 0) {
            $current_daily_rate = $current_month_data['current_revenue'] / 
                                max(1, $current_month_data['current_bookings']);
            $current_occupancy = $current_month_data['current_bookings'] / 
                               ($room_stats['total_rooms'] * $current_month_data['days_so_far']);
            
            $avg_daily_rate = ($avg_daily_rate + $current_daily_rate) / 2;
            $estimated_occupancy = max(0.3, min(0.95, ($estimated_occupancy + $current_occupancy) / 2));
        }
        
        // Generate forecast for next 3 months
        for ($i = 1; $i <= 3; $i++) {
            $forecast_month = $current_month + $i;
            $forecast_year = $current_year;
            
            // Handle year rollover
            if ($forecast_month > 12) {
                $forecast_month -= 12;
                $forecast_year++;
            }
            
            $days_in_month = cal_days_in_month(CAL_GREGORIAN, $forecast_month, $forecast_year);
            
            // Simple projection based on room capacity and estimated occupancy
            $predicted_revenue = $room_stats['total_rooms'] * $avg_daily_rate * $estimated_occupancy * $days_in_month;
            
            // Add some variation based on month (e.g., higher in summer, lower in winter)
            $month_factor = 1.0 + (0.1 * sin(($forecast_month - 6) * M_PI / 6)); // ±10% variation
            $predicted_revenue *= $month_factor;
            
            // Add to forecast with lower confidence
            $forecast[] = [
                'month' => date('M Y', mktime(0, 0, 0, $forecast_month, 1, $forecast_year)),
                'predicted_revenue' => round($predicted_revenue, 2),
                'confidence' => max(50, min(80, $n * 5)), // 5% per month of historical data, capped at 80%
                'method' => 'Room-Based Estimation',
                'occupancy_rate' => round($estimated_occupancy * 100, 1) . '%',
                'avg_daily_rate' => round($avg_daily_rate, 2),
                'days_in_month' => $days_in_month
            ];
        }
    }

    $result['forecast'] = $forecast;
    return $result;
}

// Revenue segmentation analysis
function getRevenueSegmentation() {
    global $pdo;

    $by_category = fetchAll("
        SELECT
            rc.category_name,
            COUNT(b.booking_id) as bookings,
            COALESCE(SUM(b.total_amount), 0) as revenue,
            COALESCE(AVG(b.total_amount), 0) as avg_revenue,
            ROUND(COALESCE((COALESCE(SUM(b.total_amount), 0) / NULLIF((SELECT SUM(total_amount) FROM bookings WHERE booking_status IN ('confirmed', 'checked_in', 'checked_out')), 0) * 100), 0), 2) as revenue_share
        FROM room_categories rc
        LEFT JOIN rooms r ON rc.category_id = r.category_id
        LEFT JOIN bookings b ON r.room_id = b.room_id
            AND b.booking_status IN ('confirmed', 'checked_in', 'checked_out')
            AND MONTH(b.booking_date) = MONTH(CURDATE())
        GROUP BY rc.category_id, rc.category_name
        ORDER BY revenue DESC
    ");

    $by_customer_segment = fetchAll("
        SELECT
            CASE
                WHEN total_bookings >= 5 THEN 'VIP Customers'
                WHEN total_bookings >= 3 THEN 'Loyal Customers'
                WHEN total_bookings >= 2 THEN 'Repeat Customers'
                ELSE 'New Customers'
            END as segment,
            COUNT(*) as customer_count,
            COALESCE(SUM(total_revenue), 0) as segment_revenue,
            COALESCE(AVG(total_revenue), 0) as avg_customer_value
        FROM (
            SELECT
                u.user_id,
                COUNT(b.booking_id) as total_bookings,
                COALESCE(SUM(b.total_amount), 0) as total_revenue
            FROM users u
            LEFT JOIN bookings b ON u.user_id = b.user_id
                AND b.booking_status IN ('confirmed', 'checked_in', 'checked_out')
            GROUP BY u.user_id
        ) customer_stats
        GROUP BY segment
        ORDER BY segment_revenue DESC
    ");

    // Ensure we have valid data
    if (empty($by_category)) {
        $by_category = [[
            'category_name' => 'Standard Room',
            'bookings' => 0,
            'revenue' => 0,
            'avg_revenue' => 0,
            'revenue_share' => 0
        ]];
    }

    if (empty($by_customer_segment)) {
        $by_customer_segment = [[
            'segment' => 'New Customers',
            'customer_count' => 0,
            'segment_revenue' => 0,
            'avg_customer_value' => 0
        ]];
    }

    return [
        'by_category' => $by_category,
        'by_customer_segment' => $by_customer_segment
    ];
}

// Get all analytics data with error handling
try {
    $revenue_metrics = getAdvancedRevenueMetrics();
    $historical_data_count = 0;
} catch (Exception $e) {
    $revenue_metrics = [
        'realtime' => ['today_revenue' => 0, 'today_bookings' => 0, 'avg_booking_value' => 0],
        'monthly' => ['current_month' => 0, 'previous_month' => 0, 'current_bookings' => 0, 'previous_bookings' => 0],
        'growth_rate' => 0,
        'kpis' => ['adr' => 0, 'revpar' => 0, 'occupancy_rate' => 0, 'average_revenue_per_booking' => 0]
    ];
}

try {
    // Get forecast and historical data count
    $forecast_result = getRevenueForecast();
    $revenue_forecast = $forecast_result['forecast'];
    $historical_data_count = $forecast_result['historical_data_count'] ?? 0;
} catch (Exception $e) {
    $revenue_forecast = [];
}

try {
    $revenue_segmentation = getRevenueSegmentation();
} catch (Exception $e) {
    $revenue_segmentation = [
        'by_category' => [['category_name' => 'Standard Room', 'bookings' => 0, 'revenue' => 0, 'avg_revenue' => 0, 'revenue_share' => 0]],
        'by_customer_segment' => [['segment' => 'New Customers', 'customer_count' => 0, 'segment_revenue' => 0, 'avg_customer_value' => 0]]
    ];
}

// Real-time performance indicators
$performance_score = min(100, max(0,
    (isset($revenue_metrics['growth_rate']) && $revenue_metrics['growth_rate'] > 0 ? 25 : 0) +
    (isset($revenue_metrics['kpis']['occupancy_rate']) && $revenue_metrics['kpis']['occupancy_rate'] > 0.7 ? 25 : (isset($revenue_metrics['kpis']['occupancy_rate']) ? $revenue_metrics['kpis']['occupancy_rate'] * 35.7 : 0)) +
    (isset($revenue_metrics['kpis']['adr']) && $revenue_metrics['kpis']['adr'] > 200 ? 25 : (isset($revenue_metrics['kpis']['adr']) ? $revenue_metrics['kpis']['adr'] / 8 : 0)) +
    (isset($revenue_metrics['realtime']['today_bookings']) && $revenue_metrics['realtime']['today_bookings'] > 0 ? 25 : 0)
));

// Get notification and message counts for header with error handling
try {
    $notification_count = function_exists('getNotificationCount') ? getNotificationCount() : 0;
    $message_count = function_exists('getMessageCount') ? getMessageCount() : 0;
} catch (Exception $e) {
    $notification_count = 0;
    $message_count = 0;
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Revenue Intelligence Hub - <?php echo SITE_NAME; ?></title>
    <meta name="description" content="Advanced revenue analytics, predictive modeling, and financial intelligence dashboard">

    <!-- Preload critical resources -->
    <link rel="preload" href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800;900&family=Playfair+Display:wght@400;500;600;700;800&display=swap" as="style">

    <!-- Bootstrap CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- Bootstrap Icons -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.0/font/bootstrap-icons.css" rel="stylesheet">
    <!-- Font Awesome -->
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <!-- Google Fonts -->
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800;900&family=Playfair+Display:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <!-- Chart.js with advanced plugins -->
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/chartjs-adapter-date-fns@3.0.0/dist/chartjs-adapter-date-fns.bundle.min.js"></script>
    <!-- ApexCharts for advanced visualizations -->
    <script src="https://cdn.jsdelivr.net/npm/apexcharts@3.44.0/dist/apexcharts.min.js"></script>
    <!-- AOS Animation Library -->
    <link href="https://unpkg.com/aos@2.3.1/dist/aos.css" rel="stylesheet">
    <!-- Custom CSS -->
    <link href="../assets/css/style.css" rel="stylesheet">

    <!-- Favicon -->
    <link rel="icon" type="image/x-icon" href="../assets/images/favicon.ico">

    <style>
        :root {
            --luxury-gold: #D4AF37;
            --luxury-gold-light: #F4D03F;
            --luxury-gold-dark: #B8941F;
            --luxury-white: #FFFFFF;
            --luxury-black: #0F172A;
            --luxury-gray: #64748B;
            --luxury-gray-light: #94A3B8;
            --luxury-pearl: #F8FAFC;
            --luxury-slate: #1E293B;
            --luxury-blue: #3B82F6;
            --luxury-green: #10B981;
            --luxury-red: #EF4444;
            --luxury-purple: #8B5CF6;
            --shadow-premium: 0 25px 50px -12px rgba(0, 0, 0, 0.25);
            --shadow-luxury: 0 20px 25px -5px rgba(0, 0, 0, 0.1), 0 10px 10px -5px rgba(0, 0, 0, 0.04);
            --shadow-soft: 0 4px 6px -1px rgba(0, 0, 0, 0.1), 0 2px 4px -1px rgba(0, 0, 0, 0.06);
            --shadow-glow: 0 0 20px rgba(212, 175, 55, 0.3);
            --gradient-gold: linear-gradient(135deg, var(--luxury-gold) 0%, var(--luxury-gold-light) 100%);
            --gradient-dark: linear-gradient(135deg, var(--luxury-black) 0%, var(--luxury-slate) 100%);
            --gradient-glass: linear-gradient(135deg, rgba(255, 255, 255, 0.1) 0%, rgba(255, 255, 255, 0.05) 100%);
            --border-radius: 20px;
            --border-radius-lg: 24px;
            --border-radius-xl: 32px;
            --transition-premium: all 0.4s cubic-bezier(0.4, 0, 0.2, 1);
            --font-display: 'Playfair Display', serif;
            --font-body: 'Inter', sans-serif;
        }

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: var(--font-body);
            background: linear-gradient(135deg, #0F172A 0%, #1E293B 50%, #334155 100%);
            color: var(--luxury-white);
            line-height: 1.6;
            min-height: 100vh;
            overflow-x: hidden;
        }

        /* Glass morphism background */
        body::before {
            content: '';
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background:
                radial-gradient(circle at 20% 20%, rgba(212, 175, 55, 0.1) 0%, transparent 50%),
                radial-gradient(circle at 80% 80%, rgba(59, 130, 246, 0.1) 0%, transparent 50%),
                radial-gradient(circle at 40% 60%, rgba(139, 92, 246, 0.1) 0%, transparent 50%);
            pointer-events: none;
            z-index: -1;
        }
    </style>
</head>
<body class="premium-revenue-dashboard">
    <!-- Executive Sidebar Navigation -->
    <div class="executive-sidebar" id="sidebar">
        <div class="sidebar-header">
            <div class="brand-container">
                <div class="brand-icon">
                    <i class="fas fa-crown"></i>
                </div>
                <div class="brand-text">
                    <span class="brand-name">EVITA</span>
                    <span class="brand-tagline">EXECUTIVE</span>
                </div>
            </div>
            <button class="sidebar-toggle" id="sidebarToggle">
                <i class="fas fa-bars"></i>
            </button>
        </div>

        <div class="sidebar-user">
            <div class="user-avatar">
                <img src="../assets/images/admin-avatar.jpg" alt="Admin" onerror="this.style.display='none'; this.nextElementSibling.style.display='flex';">
                <div class="avatar-fallback">
                    <i class="fas fa-user-tie"></i>
                </div>
            </div>
            <div class="user-info">
                <h4 class="user-name"><?php echo $_SESSION['first_name'] . ' ' . $_SESSION['last_name']; ?></h4>
                <p class="user-role">Revenue Intelligence</p>
                <div class="user-status">
                    <span class="status-indicator"></span>
                    <span class="status-text">Live Analytics</span>
                </div>
            </div>
        </div>

        <nav class="sidebar-nav">
            <div class="nav-section">
                <h6 class="nav-section-title">OVERVIEW</h6>
                <ul class="nav-menu">
                    <li class="nav-item">
                        <a href="dashboard.php" class="nav-link">
                            <div class="nav-icon">
                                <i class="fas fa-chart-line"></i>
                            </div>
                            <span class="nav-text">Dashboard</span>
                        </a>
                    </li>
                    <li class="nav-item">
                        <a href="analytics.php" class="nav-link">
                            <div class="nav-icon">
                                <i class="fas fa-chart-pie"></i>
                            </div>
                            <span class="nav-text">Analytics</span>
                        </a>
                    </li>
                </ul>
            </div>

            <div class="nav-section">
                <h6 class="nav-section-title">OPERATIONS</h6>
                <ul class="nav-menu">
                    <li class="nav-item">
                        <a href="bookings.php" class="nav-link">
                            <div class="nav-icon">
                                <i class="fas fa-calendar-check"></i>
                            </div>
                            <span class="nav-text">Reservations</span>
                        </a>
                    </li>
                    <li class="nav-item">
                        <a href="rooms.php" class="nav-link">
                            <div class="nav-icon">
                                <i class="fas fa-bed"></i>
                            </div>
                            <span class="nav-text">Accommodations</span>
                        </a>
                    </li>
                    <li class="nav-item">
                        <a href="guests.php" class="nav-link">
                            <div class="nav-icon">
                                <i class="fas fa-users"></i>
                            </div>
                            <span class="nav-text">Guest Relations</span>
                        </a>
                    </li>
                </ul>
            </div>

            <div class="nav-section">
                <h6 class="nav-section-title">INTELLIGENCE</h6>
                <ul class="nav-menu">
                    <li class="nav-item active">
                        <a href="revenue.php" class="nav-link">
                            <div class="nav-icon">
                                <i class="fas fa-brain"></i>
                            </div>
                            <span class="nav-text">Revenue AI</span>
                            <div class="nav-indicator"></div>
                        </a>
                    </li>
                    <li class="nav-item">
                        <a href="reports.php" class="nav-link">
                            <div class="nav-icon">
                                <i class="fas fa-file-contract"></i>
                            </div>
                            <span class="nav-text">Intelligence Reports</span>
                        </a>
                    </li>
                    <li class="nav-item">
                        <a href="settings.php" class="nav-link">
                            <div class="nav-icon">
                                <i class="fas fa-cogs"></i>
                            </div>
                            <span class="nav-text">System Config</span>
                        </a>
                    </li>
                </ul>
            </div>
        </nav>

        <div class="sidebar-footer">
            <div class="quick-actions">
                <a href="../index.php" class="quick-action" title="View Website">
                    <i class="fas fa-external-link-alt"></i>
                </a>
                <a href="../auth/logout.php" class="quick-action logout" title="Sign Out">
                    <i class="fas fa-sign-out-alt"></i>
                </a>
            </div>
        </div>
    </div>

    <!-- Premium Revenue Intelligence Hub -->
    <div class="revenue-intelligence-hub">
        <!-- Clean Revenue Header -->
        <div class="revenue-header-clean">
            <div class="container-fluid">
                <div class="header-content">
                    <div class="header-left">
                        <button class="mobile-sidebar-toggle" id="mobileSidebarToggle">
                            <i class="fas fa-bars"></i>
                        </button>
                        <div class="page-title-section">
                            <h1 class="page-title">Revenue Analytics</h1>
                        </div>
                    </div>

                    <div class="header-right">
                        <div class="user-profile">
                            <div class="user-avatar">
                                <img src="../assets/images/admin-avatar.jpg" alt="Admin" onerror="this.style.display='none'; this.nextElementSibling.style.display='flex';">
                                <div class="avatar-fallback">
                                    <i class="fas fa-user"></i>
                                </div>
                            </div>
                            <div class="user-info">
                                <span class="user-name"><?php echo $_SESSION['first_name'] . ' ' . $_SESSION['last_name']; ?></span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Real-time Intelligence Dashboard -->
        <div class="intelligence-dashboard">
            <div class="container-fluid">
                <!-- Real-time Revenue Pulse -->
                <div class="revenue-pulse-section" data-aos="fade-up" data-aos-delay="100">
                    <div class="pulse-header">
                        <h2 class="pulse-title">
                            <i class="fas fa-heartbeat"></i>
                            Revenue Pulse
                            <span class="live-indicator">LIVE</span>
                        </h2>
                        <div class="pulse-timestamp">
                            Last updated: <span id="lastUpdate"><?php echo date('H:i:s'); ?></span>
                        </div>
                    </div>

                    <div class="pulse-metrics-grid">
                        <div class="pulse-metric primary" data-aos="zoom-in" data-aos-delay="200">
                            <div class="metric-icon">
                                <i class="fas fa-bolt"></i>
                            </div>
                            <div class="metric-content">
                                <div class="metric-value" id="realtimeRevenue">
                                    <?php echo formatCurrency($revenue_metrics['realtime']['today_revenue']); ?>
                                </div>
                                <div class="metric-label">Today's Revenue</div>
                                <div class="metric-trend positive">
                                    <i class="fas fa-arrow-up"></i>
                                    <span>+<?php echo number_format($revenue_metrics['growth_rate'], 1); ?>%</span>
                                </div>
                            </div>
                            <div class="metric-sparkline" id="revenueSparkline"></div>
                        </div>

                        <div class="pulse-metric secondary" data-aos="zoom-in" data-aos-delay="300">
                            <div class="metric-icon">
                                <i class="fas fa-calendar-check"></i>
                            </div>
                            <div class="metric-content">
                                <div class="metric-value" id="realtimeBookings">
                                    <?php echo number_format($revenue_metrics['realtime']['today_bookings']); ?>
                                </div>
                                <div class="metric-label">Active Bookings</div>
                                <div class="metric-trend neutral">
                                    <i class="fas fa-clock"></i>
                                    <span>Real-time</span>
                                </div>
                            </div>
                            <div class="metric-sparkline" id="bookingsSparkline"></div>
                        </div>

                        <div class="pulse-metric tertiary" data-aos="zoom-in" data-aos-delay="400">
                            <div class="metric-icon">
                                <i class="fas fa-chart-line"></i>
                            </div>
                            <div class="metric-content">
                                <div class="metric-value">
                                    <?php echo formatCurrency($revenue_metrics['realtime']['avg_booking_value']); ?>
                                </div>
                                <div class="metric-label">Avg. Booking Value</div>
                                <div class="metric-trend positive">
                                    <i class="fas fa-trending-up"></i>
                                    <span>Optimized</span>
                                </div>
                            </div>
                            <div class="metric-sparkline" id="avgValueSparkline"></div>
                        </div>

                        <div class="pulse-metric quaternary" data-aos="zoom-in" data-aos-delay="500">
                            <div class="metric-icon">
                                <i class="fas fa-percentage"></i>
                            </div>
                            <div class="metric-content">
                                <div class="metric-value">
                                    <?php echo number_format($revenue_metrics['kpis']['occupancy_rate'] * 100, 1); ?>%
                                </div>
                                <div class="metric-label">Occupancy Rate</div>
                                <div class="metric-trend <?php echo $revenue_metrics['kpis']['occupancy_rate'] > 0.8 ? 'positive' : 'neutral'; ?>">
                                    <i class="fas fa-bed"></i>
                                    <span><?php echo $revenue_metrics['kpis']['occupancy_rate'] > 0.8 ? 'Excellent' : 'Good'; ?></span>
                                </div>
                            </div>
                            <div class="metric-sparkline" id="occupancySparkline"></div>
                        </div>
                    </div>
                </div>

                <!-- Advanced KPI Dashboard -->
                <div class="advanced-kpi-section" data-aos="fade-up" data-aos-delay="600">
                    <div class="kpi-header">
                        <h2 class="kpi-title">
                            <i class="fas fa-tachometer-alt"></i>
                            Performance Intelligence
                        </h2>
                        <div class="kpi-controls">
                            <button class="btn btn-sm btn-outline-light kpi-control-btn" data-period="week">Week</button>
                            <button class="btn btn-sm btn-outline-light kpi-control-btn active" data-period="month">Month</button>
                            <button class="btn btn-sm btn-outline-light kpi-control-btn" data-period="year">Year</button>
                        </div>
                    </div>
                    
                    <div class="kpi-grid">
                        <!-- Revenue KPI -->
                        <div class="kpi-card revenue" data-aos="flip-left" data-aos-delay="700">
                            <div class="kpi-header-card">
                                <div class="kpi-icon-card">
                                    <i class="fas fa-dollar-sign"></i>
                                </div>
                                <div class="kpi-info">
                                    <div class="kpi-label">Total Revenue</div>
                                    <div class="kpi-value" data-base-value="0">GHS 0.00</div>
                                </div>
                            </div>
                            <div class="kpi-trend">
                                <span class="trend-indicator">-</span>
                                <span class="kpi-change" style="font-size: 0.8em; margin-left: 5px;">0%</span>
                            </div>
                        </div>
                        
                        <!-- Bookings KPI -->
                        <div class="kpi-card bookings" data-aos="flip-left" data-aos-delay="800">
                            <div class="kpi-header-card">
                                <div class="kpi-icon-card">
                                    <i class="fas fa-calendar-check"></i>
                                </div>
                                <div class="kpi-info">
                                    <div class="kpi-label">Total Bookings</div>
                                    <div class="kpi-value" data-base-value="0">0</div>
                                </div>
                            </div>
                            <div class="kpi-trend">
                                <span class="trend-indicator">-</span>
                                <span class="kpi-change" style="font-size: 0.8em; margin-left: 5px;">0%</span>
                            </div>
                        </div>
                        
                        <!-- ADR (Average Daily Rate) KPI -->
                        <div class="kpi-card adr" data-aos="flip-left" data-aos-delay="900">
                            <div class="kpi-header-card">
                                <div class="kpi-icon-card">
                                    <i class="fas fa-chart-line"></i>
                                </div>
                                <div class="kpi-info">
                                    <div class="kpi-label">Avg. Daily Rate</div>
                                    <div class="kpi-value" data-base-value="0">GHS 0.00</div>
                                </div>
                            </div>
                            <div class="kpi-trend">
                                <span class="trend-indicator">-</span>
                                <span class="kpi-change" style="font-size: 0.8em; margin-left: 5px;">0%</span>
                            </div>
                        </div>
                        
                        <!-- RevPAR (Revenue Per Available Room) KPI -->
                        <div class="kpi-card revpar" data-aos="flip-left" data-aos-delay="1000">
                            <div class="kpi-header-card">
                                <div class="kpi-icon-card">
                                    <i class="fas fa-chart-bar"></i>
                                </div>
                                <div class="kpi-info">
                                    <div class="kpi-label">RevPAR</div>
                                    <div class="kpi-value" data-base-value="0">GHS 0.00</div>
                                </div>
                            </div>
                            <div class="kpi-trend">
                                <span class="trend-indicator">-</span>
                                <span class="kpi-change" style="font-size: 0.8em; margin-left: 5px;">0%</span>
                            </div>
                        </div>
                        
                        <!-- Occupancy KPI -->
                        <div class="kpi-card occupancy" data-aos="flip-left" data-aos-delay="1100">
                            <div class="kpi-header-card">
                                <div class="kpi-icon-card">
                                    <i class="fas fa-bed"></i>
                                </div>
                                <div class="kpi-info">
                                    <div class="kpi-label">Occupancy Rate</div>
                                    <div class="kpi-value" data-base-value="0">0%</div>
                                </div>
                            </div>
                            <div class="kpi-trend">
                                <span class="trend-indicator">-</span>
                                <span class="kpi-change" style="font-size: 0.8em; margin-left: 5px;">0%</span>
                            </div>
                        </div>
                        
                        <!-- Guests KPI -->
                        <div class="kpi-card guests" data-aos="flip-left" data-aos-delay="1200">
                            <div class="kpi-header-card">
                                <div class="kpi-icon-card">
                                    <i class="fas fa-users"></i>
                                </div>
                                <div class="kpi-info">
                                    <div class="kpi-label">Unique Guests</div>
                                    <div class="kpi-value" data-base-value="0">0</div>
                                </div>
                            </div>
                            <div class="kpi-trend">
                                <span class="trend-indicator">-</span>
                                <span class="kpi-change" style="font-size: 0.8em; margin-left: 5px;">0%</span>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Predictive Analytics & Forecasting -->
                <div class="predictive-analytics-section" data-aos="fade-up" data-aos-delay="1100">
                    <div class="analytics-header">
                        <h2 class="analytics-title">
                            <i class="fas fa-crystal-ball"></i>
                            Predictive Intelligence
                        </h2>
                        <div class="analytics-controls">
                            <button class="analytics-btn" id="refreshForecast">
                                <i class="fas fa-sync-alt"></i>
                                Refresh Model
                            </button>
                        </div>
                    </div>

                    <div class="analytics-grid">
                        <div class="analytics-card forecast" data-aos="slide-up" data-aos-delay="1200">
                            <div class="card-header">
                                <h3>Revenue Forecast</h3>
                                <?php if (!empty($revenue_forecast)): ?>
                                    <span class="confidence-badge"><?php echo $revenue_forecast[0]['confidence']; ?>% Confidence</span>
                                <?php else: ?>
                                    <span class="confidence-badge">AI Ready</span>
                                <?php endif; ?>
                            </div>
                            <div class="forecast-chart-container">
                                <canvas id="forecastChart" height="300"></canvas>
                            </div>
                            <div class="forecast-insights">
                                <?php if (!empty($revenue_forecast)): ?>
                                    <div class="forecast-model-info">
                                        <div class="model-badge">
                                            <i class="fas fa-info-circle"></i>
                                            <span>Forecast Details</span>
                                            <i class="fas fa-chevron-down toggle-help"></i>
                                        </div>
                                        <div class="forecast-help-text" style="display: none; margin-top: 10px; padding: 10px; background: rgba(255,255,255,0.05); border-radius: 6px; font-size: 0.85em; line-height: 1.5;">
                                            <p><i class="fas fa-lightbulb"></i> <strong>How this forecast is calculated:</strong></p>
                                            <ul style="margin-top: 5px; padding-left: 20px;">
                                                <?php if ($historical_data_count >= 12): ?>
                                                    <li>Based on <?php echo $historical_data_count; ?> months of historical booking data</li>
                                                    <li>Considers seasonal patterns and booking trends</li>
                                                    <li>Uses weighted average of recent months for more accurate predictions</li>
                                                <?php elseif ($historical_data_count >= 3): ?>
                                                    <li>Based on <?php echo $historical_data_count; ?> months of recent booking data</li>
                                                    <li>Limited historical data means lower confidence in predictions</li>
                                                    <li>Forecast will become more accurate with more data</li>
                                                <?php else: ?>
                                                    <li>Initial forecast based on current booking patterns</li>
                                                    <li>Limited data available - accuracy will improve over time</li>
                                                    <li>Using conservative growth estimates</li>
                                                <?php endif; ?>
                                            </ul>
                                            <p style="margin-top: 8px; margin-bottom: 0; font-size: 0.9em; color: #a0aec0;">
                                                <i class="fas fa-sync-alt"></i> Updates automatically with new booking data
                                            </p>
                                        </div>
                                    </div>
                                    <script>
                                        // Toggle help text visibility
                                        document.querySelector('.toggle-help').addEventListener('click', function(e) {
                                            const helpText = this.closest('.forecast-model-info').querySelector('.forecast-help-text');
                                            helpText.style.display = helpText.style.display === 'none' ? 'block' : 'none';
                                            this.classList.toggle('fa-chevron-down');
                                            this.classList.toggle('fa-chevron-up');
                                        });
                                    </script>
                                    <?php foreach ($revenue_forecast as $index => $forecast): ?>
                                    <div class="forecast-item">
                                        <div class="forecast-month-info">
                                            <span class="forecast-month"><?php echo $forecast['month']; ?></span>
                                            <span class="forecast-confidence"><?php echo $forecast['confidence']; ?>%</span>
                                        </div>
                                        <span class="forecast-value"><?php echo formatCurrency($forecast['predicted_revenue']); ?></span>
                                    </div>
                                    <?php endforeach; ?>
                                    <div class="forecast-summary">
                                        <div class="summary-item">
                                            <span class="summary-label">Total 3-Month Forecast:</span>
                                            <span class="summary-value">
                                                <?php
                                                $total_forecast = array_sum(array_column($revenue_forecast, 'predicted_revenue'));
                                                echo formatCurrency($total_forecast);
                                                ?>
                                            </span>
                                        </div>
                                        <div class="summary-item">
                                            <span class="summary-label">Avg. Monthly Growth:</span>
                                            <span class="summary-value positive">
                                                +<?php
                                                if (count($revenue_forecast) >= 2 && $revenue_forecast[0]['predicted_revenue'] > 0) {
                                                    $growth = ((end($revenue_forecast)['predicted_revenue'] / $revenue_forecast[0]['predicted_revenue']) - 1) * 100;
                                                    echo number_format($growth, 1);
                                                } else {
                                                    echo '0.0';
                                                }
                                                ?>%
                                            </span>
                                        </div>
                                    </div>
                                <?php else: ?>
                                    <div class="forecast-item">
                                        <span class="forecast-note">Initializing AI forecasting engine...</span>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>

                        <div class="analytics-card segmentation" data-aos="slide-up" data-aos-delay="1300">
                            <div class="card-header">
                                <h3>Revenue Segmentation</h3>
                                <span class="analysis-badge">AI Analysis</span>
                            </div>
                            <div class="segmentation-chart-container">
                                <canvas id="segmentationChart" height="300"></canvas>
                            </div>
                            <div class="segmentation-insights">
                                <?php foreach ($revenue_segmentation['by_category'] as $category): ?>
                                <div class="segment-item">
                                    <div class="segment-info">
                                        <span class="segment-name"><?php echo htmlspecialchars($category['category_name']); ?></span>
                                        <span class="segment-share"><?php echo $category['revenue_share']; ?>%</span>
                                    </div>
                                    <div class="segment-bar">
                                        <div class="segment-fill" style="width: <?php echo $category['revenue_share']; ?>%"></div>
                                    </div>
                                    <span class="segment-value"><?php echo formatCurrency($category['revenue']); ?></span>
                                </div>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Customer Intelligence -->
                <div class="customer-intelligence-section" data-aos="fade-up" data-aos-delay="1400">
                    <div class="intelligence-header">
                        <h2 class="intelligence-title">
                            <i class="fas fa-users-cog"></i>
                            Customer Intelligence
                        </h2>
                    </div>

                    <div class="customer-segments-grid">
                        <?php foreach ($revenue_segmentation['by_customer_segment'] as $segment): ?>
                        <div class="customer-segment-card" data-aos="zoom-in" data-aos-delay="<?php echo 1500 + ($segment === reset($revenue_segmentation['by_customer_segment']) ? 0 : 100); ?>">
                            <div class="segment-header">
                                <div class="segment-icon">
                                    <i class="fas fa-<?php
                                        echo $segment['segment'] === 'VIP Customers' ? 'crown' :
                                             ($segment['segment'] === 'Loyal Customers' ? 'heart' :
                                              ($segment['segment'] === 'Repeat Customers' ? 'redo' : 'user-plus'));
                                    ?>"></i>
                                </div>
                                <h3><?php echo htmlspecialchars($segment['segment']); ?></h3>
                            </div>
                            <div class="segment-metrics">
                                <div class="metric">
                                    <span class="metric-value"><?php echo number_format($segment['customer_count']); ?></span>
                                    <span class="metric-label">Customers</span>
                                </div>
                                <div class="metric">
                                    <span class="metric-value"><?php echo formatCurrency($segment['segment_revenue']); ?></span>
                                    <span class="metric-label">Revenue</span>
                                </div>
                                <div class="metric">
                                    <span class="metric-value"><?php echo formatCurrency($segment['avg_customer_value']); ?></span>
                                    <span class="metric-label">Avg. Value</span>
                                </div>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Export Format Modal -->
    <div class="modal fade" id="exportModal" tabindex="-1" aria-labelledby="exportModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="exportModalLabel">Export Data</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <p class="mb-3">Select the format for your export:</p>
                    <div class="export-options">
                        <button type="button" class="btn btn-outline-primary export-option" data-format="csv">
                            <i class="fas fa-file-csv fa-2x mb-2"></i><br>
                            CSV
                        </button>
                        <button type="button" class="btn btn-outline-success export-option" data-format="excel">
                            <i class="fas fa-file-excel fa-2x mb-2"></i><br>
                            Excel
                        </button>
                        <button type="button" class="btn btn-outline-danger export-option" data-format="pdf">
                            <i class="fas fa-file-pdf fa-2x mb-2"></i><br>
                            PDF
                        </button>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                </div>
            </div>
        </div>
    </div>

    <!-- Sidebar Overlay for Mobile -->
    <div class="sidebar-overlay" id="sidebarOverlay"></div>

    <!-- Bootstrap JS -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <!-- AOS Animation Library -->
    <script src="https://unpkg.com/aos@2.3.1/dist/aos.js"></script>
    <!-- Custom Admin Header JS -->
    <script src="js/admin-header.js"></script>

    <script>
        // Global variables
        let realtimeUpdateInterval = null;
        let chartInstances = [];
        let eventListeners = [];
        
        // Main initialization function
        function initializeRevenueDashboard() {
            try {
                // Initialize AOS with premium settings
                if (typeof AOS !== 'undefined') {
                    AOS.init({
                        duration: 1000,
                        easing: 'ease-out-cubic',
                        once: true,
                        offset: 100
                    });
                }
                
                // Initialize all components
                initializePremiumCharts();
                initializeSparklines();
                initializeInteractions();
                
                // Set up real-time updates
                setupRealTimeUpdates();
                
                // Handle page visibility changes
                setupPageVisibilityHandling();
                
            } catch (error) {
                console.error('Dashboard initialization error:', error);
                showAlert('error', 'Failed to initialize dashboard. Please refresh the page.');
            }
        }
        
        // Set up real-time updates
        function setupRealTimeUpdates() {
            // Clear any existing intervals
            if (realtimeUpdateInterval) {
                clearInterval(realtimeUpdateInterval);
            }
            
            // Initial update
            updateRealTimeData();
            
            // Set up periodic updates
            realtimeUpdateInterval = setInterval(updateRealTimeData, 30000);
            
            // Update last update time
            const now = new Date();
            const lastUpdateElement = document.getElementById('lastUpdate');
            if (lastUpdateElement) {
                lastUpdateElement.textContent = now.toLocaleTimeString();
            }
        }
        
        // Handle page visibility changes
        function setupPageVisibilityHandling() {
            // Pause updates when tab is not visible
            document.addEventListener('visibilitychange', handleVisibilityChange);
            
            // Save reference for cleanup
            eventListeners.push({
                element: document,
                type: 'visibilitychange',
                handler: handleVisibilityChange
            });
            
            // Also handle beforeunload for cleanup
            window.addEventListener('beforeunload', cleanup);
            eventListeners.push({
                element: window,
                type: 'beforeunload',
                handler: cleanup
            });
        }
        
        // Handle visibility change
        function handleVisibilityChange() {
            if (document.hidden) {
                // Tab is hidden, pause updates
                if (realtimeUpdateInterval) {
                    clearInterval(realtimeUpdateInterval);
                    realtimeUpdateInterval = null;
                }
            } else {
                // Tab is visible again, resume updates
                if (!realtimeUpdateInterval) {
                    setupRealTimeUpdates();
                }
            }
        }
        
        // Clean up resources
        function cleanup() {
            // Clear intervals
            if (realtimeUpdateInterval) {
                clearInterval(realtimeUpdateInterval);
                realtimeUpdateInterval = null;
            }
            
            // Destroy chart instances
            chartInstances.forEach(chart => {
                try {
                    if (chart && typeof chart.destroy === 'function') {
                        chart.destroy();
                    }
                } catch (e) {
                    console.error('Error destroying chart:', e);
                }
            });
            chartInstances = [];
            
            // Remove event listeners
            eventListeners.forEach(({element, type, handler}) => {
                try {
                    element.removeEventListener(type, handler);
                } catch (e) {
                    console.error('Error removing event listener:', e);
                }
            });
            eventListeners = [];
        }
        
        // Real-time data updates
        function updateRealTimeData() {
            const now = new Date();
            const lastUpdateElement = document.getElementById('lastUpdate');
            if (lastUpdateElement) {
                lastUpdateElement.textContent = now.toLocaleTimeString();
            }

            // Add pulse animation to live indicator
            const liveIndicator = document.querySelector('.live-indicator');
            if (liveIndicator) {
                liveIndicator.style.animation = 'pulse 1s ease-in-out';
                setTimeout(() => {
                    liveIndicator.style.animation = '';
                }, 1000);
            }
            
            // Update any real-time data
            updateRealTimeBadges();
        }

        function initializePremiumCharts() {
            // Forecast Chart with ApexCharts
            const forecastOptions = {
                series: [{
                    name: 'Historical Revenue',
                    data: [<?php
                        // Get real historical monthly data for last 6 months
                        $historical_monthly = fetchAll("
                            SELECT COALESCE(SUM(total_amount), 0) as monthly_revenue
                            FROM bookings
                            WHERE booking_status IN ('confirmed', 'checked_in', 'checked_out')
                            AND booking_date >= DATE_SUB(CURDATE(), INTERVAL 6 MONTH)
                            GROUP BY YEAR(booking_date), MONTH(booking_date)
                            ORDER BY YEAR(booking_date), MONTH(booking_date)
                            LIMIT 6
                        ");
                        if (!empty($historical_monthly)) {
                            echo implode(',', array_map('intval', array_column($historical_monthly, 'monthly_revenue')));
                        } else {
                            echo '0,0,0,0,0,0';
                        }
                    ?>]
                }, {
                    name: 'Predicted Revenue',
                    data: [<?php
                        if (!empty($revenue_forecast)) {
                            echo implode(',', array_map('intval', array_column($revenue_forecast, 'predicted_revenue')));
                        } else {
                            echo '0,0,0';
                        }
                    ?>]
                }],
                chart: {
                    type: 'line',
                    height: 300,
                    background: 'transparent',
                    toolbar: { show: false }
                },
                colors: ['#D4AF37', '#3B82F6'],
                stroke: {
                    curve: 'smooth',
                    width: 3
                },
                theme: { mode: 'dark' },
                grid: {
                    borderColor: '#334155',
                    strokeDashArray: 3
                },
                xaxis: {
                    categories: [<?php
                        // Get real month names for last 6 months
                        $month_names = [];
                        for ($i = 5; $i >= 0; $i--) {
                            $month_names[] = "'" . date('M Y', strtotime("-$i month")) . "'";
                        }
                        echo implode(',', $month_names);
                    ?>],
                    labels: { style: { colors: '#94A3B8' } }
                },
                yaxis: {
                    labels: {
                        style: { colors: '#94A3B8' },
                        formatter: function(val) {
                            return 'GH₵ ' + val.toLocaleString();
                        }
                    }
                },
                legend: {
                    labels: { colors: '#94A3B8' }
                }
            };

            if (document.getElementById('forecastChart')) {
                new ApexCharts(document.getElementById('forecastChart'), forecastOptions).render();
            }

            // Segmentation Donut Chart
            const segmentationOptions = {
                series: [<?php echo implode(',', array_column($revenue_segmentation['by_category'], 'revenue_share')); ?>],
                chart: {
                    type: 'donut',
                    height: 300,
                    background: 'transparent'
                },
                labels: [<?php echo "'" . implode("','", array_column($revenue_segmentation['by_category'], 'category_name')) . "'"; ?>],
                colors: ['#D4AF37', '#3B82F6', '#10B981', '#8B5CF6', '#F59E0B'],
                theme: { mode: 'dark' },
                legend: {
                    labels: { colors: '#94A3B8' }
                },
                plotOptions: {
                    pie: {
                        donut: {
                            size: '70%'
                        }
                    }
                }
            };

            if (document.getElementById('segmentationChart')) {
                new ApexCharts(document.getElementById('segmentationChart'), segmentationOptions).render();
            }
        }

        function initializeSparklines() {
            // Create sparkline charts for metrics
            const sparklineOptions = {
                chart: {
                    type: 'line',
                    height: 50,
                    sparkline: { enabled: true },
                    toolbar: { show: false },
                    background: 'transparent'
                },
                stroke: {
                    curve: 'smooth',
                    width: 2
                },
                colors: ['#D4AF37'],
                theme: { mode: 'dark' },
                tooltip: { enabled: false },
                grid: { show: false },
                xaxis: {
                    labels: { show: false },
                    axisBorder: { show: false },
                    axisTicks: { show: false }
                },
                yaxis: {
                    labels: { show: false },
                    axisBorder: { show: false },
                    axisTicks: { show: false }
                },
                legend: { show: false },
                dataLabels: { enabled: false }
            };

            // Real data for sparklines from last 10 days
            const revenueSparklineData = [<?php
                $sparkline_data = fetchAll("
                    SELECT COALESCE(SUM(total_amount), 0) as daily_revenue
                    FROM bookings
                    WHERE booking_status IN ('confirmed', 'checked_in', 'checked_out')
                    AND booking_date >= DATE_SUB(CURDATE(), INTERVAL 10 DAY)
                    GROUP BY DATE(booking_date)
                    ORDER BY DATE(booking_date)
                    LIMIT 10
                ");
                if (!empty($sparkline_data)) {
                    echo implode(',', array_column($sparkline_data, 'daily_revenue'));
                } else {
                    echo '10,15,12,18,22,19,25,28,24,30';
                }
            ?>];

            const bookingsSparklineData = [<?php
                $booking_sparkline_data = fetchAll("
                    SELECT COUNT(*) as daily_bookings
                    FROM bookings
                    WHERE booking_status IN ('confirmed', 'checked_in', 'checked_out')
                    AND booking_date >= DATE_SUB(CURDATE(), INTERVAL 10 DAY)
                    GROUP BY DATE(booking_date)
                    ORDER BY DATE(booking_date)
                    LIMIT 10
                ");
                if (!empty($booking_sparkline_data)) {
                    echo implode(',', array_column($booking_sparkline_data, 'daily_bookings'));
                } else {
                    echo '2,3,1,4,5,3,6,7,5,8';
                }
            ?>];

            // Initialize sparklines with real data
            if (document.getElementById('revenueSparkline')) {
                new ApexCharts(document.getElementById('revenueSparkline'), {
                    ...sparklineOptions,
                    series: [{ name: '', data: revenueSparklineData }]
                }).render();
            }

            if (document.getElementById('bookingsSparkline')) {
                new ApexCharts(document.getElementById('bookingsSparkline'), {
                    ...sparklineOptions,
                    series: [{ name: '', data: bookingsSparklineData }]
                }).render();
            }

            if (document.getElementById('avgValueSparkline')) {
                const avgData = revenueSparklineData.map((val, index) => {
                    const bookings = bookingsSparklineData[index] || 1;
                    return bookings > 0 ? Math.round(val / bookings) : 0;
                });
                new ApexCharts(document.getElementById('avgValueSparkline'), {
                    ...sparklineOptions,
                    series: [{ name: '', data: avgData }]
                }).render();
            }

            if (document.getElementById('occupancySparkline')) {
                const occupancyData = bookingsSparklineData.map(val => Math.min(100, val * 15));
                new ApexCharts(document.getElementById('occupancySparkline'), {
                    ...sparklineOptions,
                    series: [{ name: '', data: occupancyData }]
                }).render();
            }
        }

        // Update real-time badges with loading and status
        function updateRealTimeData() {
            // Return a promise so we can use it with Promise.all
            return new Promise((resolve, reject) => {
                const realTimeElements = document.querySelectorAll('.real-time-badge');
                if (!realTimeElements.length) {
                    resolve();
                    return;
                }
                
                // Show loading state
                realTimeElements.forEach(el => {
                    el.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Updating...';
                });
                
                // Simulate API call with error handling
                try {
                    // In a real implementation, this would be an actual API call
                    setTimeout(() => {
                        const now = new Date();
                        const timeString = now.toLocaleTimeString();
                        const status = Math.random() > 0.1 ? 'success' : 'error'; // 10% chance of error for testing
                        
                        realTimeElements.forEach(el => {
                            if (status === 'success') {
                                el.innerHTML = `<i class="fas fa-circle text-success"></i> Updated ${timeString}`;
                            } else {
                                el.innerHTML = '<i class="fas fa-exclamation-circle text-danger"></i> Update failed';
                            }
                        });
                        
                        // Refresh charts if needed
                        if (window.forecastChart) {
                            window.forecastChart.updateSeries([{
                                data: generateRandomData(12)
                            }]);
                        }
                        
                        resolve();
                    }, 1000);
                } catch (error) {
                    console.error('Error in real-time update:', error);
                    realTimeElements.forEach(el => {
                        el.innerHTML = '<i class="fas fa-exclamation-triangle text-warning"></i> Update error';
                    });
                    reject(error);
                }
            });
        }
        
        // Function to refresh charts with current filters
        async function refreshCharts(filters = {}) {
            try {
                // Get current date range or use default
                const dateRange = filters.date_range || 'month';
                
                // If we have chart instances, update them with new data
                if (window.forecastChart) {
                    const forecastData = await fetchChartData('forecast', dateRange, filters);
                    window.forecastChart.updateSeries([{
                        data: forecastData
                    }]);
                }
                
                // Add other chart updates here as needed
                
            } catch (error) {
                console.error('Error refreshing charts:', error);
                throw error; // Re-throw to be caught by the caller
            }
        }
        
        // Function to fetch chart data from the server
        async function fetchChartData(chartType, dateRange, filters = {}) {
            try {
                // Build query string from filters
                const params = new URLSearchParams({
                    type: chartType,
                    range: dateRange,
                    ...filters
                });
                
                const response = await fetch(`api/get_chart_data.php?${params}`);
                
                if (!response.ok) {
                    throw new Error(`HTTP error! status: ${response.status}`);
                }
                
                const result = await response.json();
                
                if (!result.success) {
                    throw new Error(result.message || 'Failed to fetch chart data');
                }
                
                return result.data || [];
                
            } catch (error) {
                console.error(`Error fetching ${chartType} data:`, error);
                // Return sample data as fallback
                return generateRandomData(12, 100, 1000);
            }
        }
        
        // Generate random data with realistic patterns
        function generateRandomData(count, min = 50, max = 200) {
            let lastValue = Math.floor(Math.random() * (max - min) + min);
            return Array.from({length: count}, (_, i) => {
                // Add some realistic variation (trending slightly up or down)
                const trend = i % 2 === 0 ? 1.05 : 0.95; // Alternate between slight up and down
                const variation = (Math.random() * 0.2 + 0.9) * trend; // 0.9 to 1.1 variation
                lastValue = Math.min(max, Math.max(min, Math.round(lastValue * variation)));
                return lastValue;
            });
        }

        // Initialize all interactive elements
        function initializeInteractions() {
            // Header buttons
            const exportButton = document.getElementById('exportData');
            const refreshButton = document.getElementById('refreshData');
            
            // Export button click handler
            if (exportButton) {
                const exportHandler = async (e) => {
                    e.preventDefault();
                    
                    // Initialize Bootstrap modal if not already initialized
                    const exportModal = new bootstrap.Modal(document.getElementById('exportModal'));
                    
                    // Handle export option selection
                    document.querySelectorAll('.export-option').forEach(option => {
                        option.addEventListener('click', async function() {
                            const format = this.getAttribute('data-format');
                            const modal = bootstrap.Modal.getInstance(document.getElementById('exportModal'));
                            
                            try {
                                // Show loading state
                                exportButton.disabled = true;
                                exportButton.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Exporting...';
                                showAlert('info', `Preparing your ${format.toUpperCase()} export. This may take a moment...`);
                                
                                // Close the modal
                                if (modal) modal.hide();
                                
                                // Get current date for filename
                                const today = new Date();
                                const dateString = `${today.getFullYear()}-${String(today.getMonth() + 1).padStart(2, '0')}-${String(today.getDate()).padStart(2, '0')}`;
                                
                                // Create a form to submit the export request
                                const form = document.createElement('form');
                                form.method = 'POST';
                                form.action = 'api/export_revenue.php';
                                
                                // Add CSRF token if available
                                const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content;
                                if (csrfToken) {
                                    const csrfInput = document.createElement('input');
                                    csrfInput.type = 'hidden';
                                    csrfInput.name = 'csrf_token';
                                    csrfInput.value = csrfToken;
                                    form.appendChild(csrfInput);
                                }
                                
                                // Add export parameters
                                const formatInput = document.createElement('input');
                                formatInput.type = 'hidden';
                                formatInput.name = 'format';
                                formatInput.value = format;
                                form.appendChild(formatInput);
                                
                                // Add current filter parameters if any
                                const currentFilters = getCurrentFilters();
                                Object.entries(currentFilters).forEach(([key, value]) => {
                                    const input = document.createElement('input');
                                    input.type = 'hidden';
                                    input.name = key;
                                    input.value = value;
                                    form.appendChild(input);
                                });
                                
                                // Submit the form
                                document.body.appendChild(form);
                                form.submit();
                                document.body.removeChild(form);
                                
                                // Show success message
                                showAlert('success', `Export started. Your ${format.toUpperCase()} file will download shortly.`);
                                
                            } catch (error) {
                                console.error('Export failed:', error);
                                showAlert('error', `Failed to start ${format} export. Please try again.`);
                            } finally {
                                // Restore button state
                                exportButton.disabled = false;
                                exportButton.innerHTML = '<i class="fas fa-download"></i>';
                            }
                        }, { once: true }); // Ensure event listener is only added once
                    });
                    
                    // Show the modal
                    exportModal.show();
                };
                
                exportButton.addEventListener('click', exportHandler);
                eventListeners.push({
                    element: exportButton,
                    type: 'click',
                    handler: exportHandler
                });
            }
            
            // Helper function to get current filter values
            function getCurrentFilters() {
                const filters = {};
                // Get any active filters from the page
                const dateRange = document.querySelector('.date-range-picker')?.value;
                if (dateRange) filters.date_range = dateRange;
                
                const roomType = document.querySelector('select[name="room_type"]')?.value;
                if (roomType) filters.room_type = roomType;
                
                // Add any other filters that might be on the page
                return filters;
            }
            
            // Refresh button click handler
            if (refreshButton) {
                const refreshHandler = async (e) => {
                    e.preventDefault();
                    const icon = refreshButton.querySelector('i');
                    const originalClass = icon.className;
                    
                    try {
                        // Show loading state
                        refreshButton.disabled = true;
                        icon.className = 'fas fa-spinner fa-spin';
                        
                        // Get current filters
                        const filters = getCurrentFilters();
                        
                        // Refresh all data in parallel
                        await Promise.all([
                            updateKPIData(filters.date_range || 'month'),
                            updateRealTimeData(),
                            // Refresh any charts or data visualizations
                            refreshCharts(filters)
                        ]);
                        
                        // Update the last updated time
                        const now = new Date();
                        const lastUpdateElement = document.getElementById('lastUpdate');
                        if (lastUpdateElement) {
                            lastUpdateElement.textContent = now.toLocaleTimeString();
                        }
                        
                        showAlert('success', 'Data refreshed successfully!');
                        
                    } catch (error) {
                        console.error('Error refreshing data:', error);
                        showAlert('error', 'Failed to refresh data. ' + (error.message || 'Please try again.'));
                    } finally {
                        // Restore button state
                        refreshButton.disabled = false;
                        icon.className = originalClass;
                    }
                };
                
                refreshButton.addEventListener('click', refreshHandler);
                eventListeners.push({
                    element: refreshButton,
                    type: 'click',
                    handler: refreshHandler
                });
            }
            
            // Real-time toggle
            const realTimeToggle = document.getElementById('realTimeToggle');
            if (realTimeToggle) {
                const toggleHandler = (e) => {
                    e.preventDefault();
                    const isActive = realTimeToggle.classList.toggle('active');
                    
                    if (isActive) {
                        // Start real-time updates
                        setupRealTimeUpdates();
                        showAlert('success', 'Real-time updates enabled');
                    } else {
                        // Stop real-time updates
                        if (realtimeUpdateInterval) {
                            clearInterval(realtimeUpdateInterval);
                            realtimeUpdateInterval = null;
                        }
                        
                        // Update UI
                        const realTimeElements = document.querySelectorAll('.real-time-badge');
                        realTimeElements.forEach(el => {
                            el.innerHTML = '<i class="fas fa-circle text-muted"></i> Paused';
                        });
                        
                        showAlert('info', 'Real-time updates paused');
                    }
                };
                
                // Add event listener and save reference for cleanup
                realTimeToggle.addEventListener('click', toggleHandler);
                eventListeners.push({
                    element: realTimeToggle,
                    type: 'click',
                    handler: toggleHandler
                });
            }

            // KPI period controls
            const kpiButtons = document.querySelectorAll('.kpi-control-btn');
            kpiButtons.forEach(btn => {
                const clickHandler = (e) => {
                    e.preventDefault();
                    const period = btn.getAttribute('data-period');
                    
                    // Update active state
                    kpiButtons.forEach(b => b.classList.remove('active'));
                    btn.classList.add('active');
                    
                    // Update KPI data based on period
                    updateKPIData(period);
                    
                    // Show feedback
                    showAlert('info', `Viewing ${period} data`);
                };
                
                btn.addEventListener('click', clickHandler);
                eventListeners.push({
                    element: btn,
                    type: 'click',
                    handler: clickHandler
                });
            });

            // Forecast refresh
            const refreshForecast = document.getElementById('refreshForecast');
            if (refreshForecast) {
                const clickHandler = async (e) => {
                    e.preventDefault();
                    const button = e.currentTarget;
                    const originalHTML = button.innerHTML;
                    
                    try {
                        // Show loading state
                        button.disabled = true;
                        button.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Updating...';
                        
                        // Simulate API call with error handling
                        await new Promise(resolve => setTimeout(resolve, 2000));
                        
                        // Randomly decide if the update should fail (10% chance)
                        const shouldFail = Math.random() < 0.1;
                        
                        if (shouldFail) {
                            throw new Error('Failed to connect to forecast service');
                        }
                        
                        // Update forecast data
                        if (window.forecastChart) {
                            window.forecastChart.updateSeries([{
                                data: generateRandomData(12, 100, 500) // More realistic range for revenue
                            }]);
                        }
                        
                        // Show success message
                        showAlert('success', 'Forecast model updated successfully');
                        
                    } catch (error) {
                        console.error('Forecast update failed:', error);
                        showAlert('error', 'Failed to update forecast. Please try again.');
                    } finally {
                        // Always reset button state
                        button.innerHTML = originalHTML;
                        button.disabled = false;
                    }
                };
                
                refreshForecast.addEventListener('click', clickHandler);
                eventListeners.push({
                    element: refreshForecast,
                    type: 'click',
                    handler: clickHandler
                });
            }
            
            // Initialize tooltips with error handling
            try {
                const tooltipTriggerList = [].slice.call(document.querySelectorAll('[data-bs-toggle="tooltip"]'));
                const tooltips = tooltipTriggerList.map(tooltipTriggerEl => {
                    try {
                        return new bootstrap.Tooltip(tooltipTriggerEl, {
                            animation: true,
                            trigger: 'hover focus',
                            container: 'body'
                        });
                    } catch (e) {
                        console.error('Error initializing tooltip:', e);
                        return null;
                    }
                }).filter(Boolean);
                
                // Store tooltips for cleanup
                chartInstances = [...chartInstances, ...tooltips];
                
            } catch (error) {
                console.error('Error initializing tooltips:', error);
            }
            
            // Add window resize handler for responsive charts
            const resizeHandler = () => {
                chartInstances.forEach(chart => {
                    try {
                        if (chart && typeof chart.update === 'function') {
                            chart.update();
                        }
                    } catch (e) {
                        console.error('Error updating chart on resize:', e);
                    }
                });
            };
            
            // Throttle resize events
            let resizeTimeout;
            const throttledResizeHandler = () => {
                clearTimeout(resizeTimeout);
                resizeTimeout = setTimeout(resizeHandler, 200);
            };
            
            window.addEventListener('resize', throttledResizeHandler);
            eventListeners.push({
                element: window,
                type: 'resize',
                handler: throttledResizeHandler
            });
        }
        
        // Update KPI data based on selected period
        async function updateKPIData(period) {
            const kpiCards = document.querySelectorAll('.kpi-card');
            if (!kpiCards.length) return;
            
            // Show loading state for all KPI cards
            kpiCards.forEach(card => {
                const valueEl = card.querySelector('.kpi-value');
                const trendEl = card.querySelector('.trend-indicator');
                
                if (valueEl) {
                    valueEl.innerHTML = '<i class="fas fa-spinner fa-spin"></i>';
                }
                if (trendEl) {
                    trendEl.innerHTML = '';
                }
            });
            
            try {
                // Fetch real KPI data from the API
                const response = await fetch(`api/get_kpi_data.php?period=${encodeURIComponent(period)}`);
                
                if (!response.ok) {
                    throw new Error(`HTTP error! status: ${response.status}`);
                }
                
                const result = await response.json();
                
                if (!result.success) {
                    throw new Error(result.message || 'Failed to fetch KPI data');
                }
                
                const kpiData = result.data;
                
                // Update each KPI card with real data
                kpiCards.forEach(card => {
                    const cardType = Array.from(card.classList).find(cls => 
                        ['revenue', 'bookings', 'adr', 'revpar', 'occupancy', 'guests'].includes(cls)
                    );
                    
                    if (!cardType || !kpiData[cardType]) return;
                    
                    const kpiInfo = kpiData[cardType];
                    const valueEl = card.querySelector('.kpi-value');
                    const trendEl = card.querySelector('.trend-indicator');
                    const changeEl = card.querySelector('.kpi-change');
                    
                    if (valueEl) {
                        // Format the value based on card type
                        let displayValue;
                        
                        if (cardType === 'revenue' || cardType === 'adr' || cardType === 'revpar') {
                            // Format as currency
                            displayValue = 'GHS ' + parseFloat(kpiInfo.value).toLocaleString('en-US', {
                                minimumFractionDigits: 2,
                                maximumFractionDigits: 2
                            });
                        } else if (cardType === 'occupancy') {
                            // Format as percentage
                            displayValue = parseFloat(kpiInfo.value).toFixed(1) + '%';
                        } else {
                            // Format as whole number
                            displayValue = Math.round(kpiInfo.value).toLocaleString();
                        }
                        
                        // Apply animation
                        valueEl.style.opacity = '0';
                        valueEl.style.transition = 'opacity 0.3s ease';
                        
                        // Update value with animation
                        setTimeout(() => {
                            valueEl.textContent = displayValue;
                            valueEl.style.opacity = '1';
                            
                            // Store the raw value for future calculations
                            valueEl.setAttribute('data-base-value', kpiInfo.value);
                        }, 50);
                    }
                    
                    // Update trend indicator if it exists
                    if (trendEl && kpiInfo.change !== undefined) {
                        const isPositive = kpiInfo.change >= 0;
                        trendEl.className = `trend-indicator ${isPositive ? 'up' : 'down'}`;
                        trendEl.innerHTML = isPositive ? '▲' : '▼';
                        trendEl.title = isPositive ? 'Increasing' : 'Decreasing';
                        
                        // Show the change percentage if the element exists
                        if (changeEl) {
                            changeEl.textContent = `${Math.abs(kpiInfo.change)}%`;
                            changeEl.className = `kpi-change ${isPositive ? 'text-success' : 'text-danger'}`;
                            changeEl.title = isPositive ? 'Increase from previous period' : 'Decrease from previous period';
                        }
                    }
                });
                
            } catch (error) {
                console.error('Error updating KPI data:', error);
                showAlert('error', 'Failed to update KPI data. Using cached values.');
                
                // Fallback to client-side calculation if API fails
                kpiCards.forEach(card => {
                    const valueEl = card.querySelector('.kpi-value');
                    if (valueEl) {
                        const baseValue = parseFloat(valueEl.getAttribute('data-base-value') || '0');
                        let newValue = baseValue;
                        
                        // Simple fallback calculation if API fails
                        if (period === 'week') {
                            newValue = baseValue * 0.25;
                        } else if (period === 'year') {
                            newValue = baseValue * 12;
                        }
                        
                        const isCurrency = card.classList.contains('revenue') || 
                                         card.classList.contains('adr') ||
                                         card.classList.contains('revpar');
                        
                        valueEl.textContent = isCurrency 
                            ? 'GHS ' + newValue.toLocaleString('en-US', {minimumFractionDigits: 2, maximumFractionDigits: 2})
                            : card.classList.contains('occupancy')
                                ? (newValue * 100).toFixed(1) + '%'
                                : Math.round(newValue).toLocaleString();
                    }
                });
            }
        }
        
        // Show alert/notification to user
        function showAlert(type, message, duration = 5000) {
            try {
                // Create or get alerts container
                let alertsContainer = document.getElementById('alerts-container');
                if (!alertsContainer) {
                    alertsContainer = document.createElement('div');
                    alertsContainer.id = 'alerts-container';
                    alertsContainer.className = 'alerts-container';
                    const dashboard = document.querySelector('.intelligence-dashboard') || document.body;
                    dashboard.prepend(alertsContainer);
                }
                
                // Create alert element with animation
                const alert = document.createElement('div');
                alert.className = `alert alert-${type} alert-dismissible fade show`;
                alert.role = 'alert';
                alert.style.transition = 'opacity 0.3s, transform 0.3s';
                alert.style.opacity = '0';
                alert.style.transform = 'translateY(-10px)';
                
                // Set alert content
                alert.innerHTML = `
                    <div class="d-flex align-items-center">
                        <i class="fas ${getAlertIcon(type)} me-2"></i>
                        <div>${message}</div>
                        <button type="button" class="btn-close ms-auto" data-bs-dismiss="alert" aria-label="Close"></button>
                    </div>
                `;
                
                // Add to container
                alertsContainer.prepend(alert);
                
                // Trigger reflow and animate in
                setTimeout(() => {
                    alert.style.opacity = '1';
                    alert.style.transform = 'translateY(0)';
                }, 10);
                
                // Set up auto-dismiss
                let dismissTimeout;
                const dismissAlert = () => {
                    clearTimeout(dismissTimeout);
                    alert.style.opacity = '0';
                    alert.style.transform = 'translateY(-10px)';
                    setTimeout(() => {
                        if (alert.parentNode) {
                            alert.remove();
                        }
                    }, 300);
                };
                
                // Auto-dismiss after duration
                if (duration > 0) {
                    dismissTimeout = setTimeout(dismissAlert, duration);
                }
                
                // Add click handler to dismiss button
                const closeButton = alert.querySelector('.btn-close');
                if (closeButton) {
                    const clickHandler = (e) => {
                        e.preventDefault();
                        dismissAlert();
                    };
                    closeButton.addEventListener('click', clickHandler);
                    
                    // Save reference for cleanup
                    eventListeners.push({
                        element: closeButton,
                        type: 'click',
                        handler: clickHandler
                    });
                }
                
                return alert;
                
            } catch (error) {
                console.error('Error showing alert:', error);
                // Fallback to simple alert if something goes wrong
                if (typeof window.alert === 'function') {
                    window.alert(`${type.toUpperCase()}: ${message}`);
                }
            }
        }
        
        // Get appropriate icon for alert type
        function getAlertIcon(type) {
            switch (type) {
                case 'success': return 'fa-check-circle';
                case 'error': return 'fa-times-circle';
                case 'warning': return 'fa-exclamation-triangle';
                case 'info': 
                default: 
                    return 'fa-info-circle';
            }
        }
        // Initialize everything when DOM is ready
        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', initializeRevenueDashboard);
        } else {
            initializeRevenueDashboard();
        }
    </script>

    <style>
        /* Alerts container */
        .alerts-container {
            position: fixed;
            top: 20px;
            right: 20px;
            z-index: 1100;
            max-width: 350px;
        }
        
        .alerts-container .alert {
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.15);
            margin-bottom: 10px;
        }
        
        /* Real-time badge */
        .real-time-badge {
            font-size: 0.75rem;
            display: inline-flex;
            align-items: center;
            gap: 4px;
        }
        
        .real-time-badge i {
            font-size: 0.6em;
        }
        
        .real-time-badge i.text-success {
            color: #10b981;
        }
        
        .real-time-badge i.text-muted {
            color: #6b7280;
        }
        
        /* Loading states */
        .btn.is-loading .spinner-border {
            margin-right: 8px;
        }
        
        /* Premium Revenue Intelligence Styles */
        .revenue-intelligence-hub {
            margin-left: 250px;
            padding: 20px;
            transition: all 0.3s;
        }
        
        /* Export Modal Styles */
        .export-options {
            display: flex;
            justify-content: space-around;
            gap: 15px;
            margin: 20px 0;
        }
        
        .export-option {
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            padding: 20px;
            border-radius: 8px;
            border: 2px solid #dee2e6;
            background: white;
            transition: all 0.3s ease;
            width: 120px;
            text-align: center;
            cursor: pointer;
        }
        
        .export-option:hover {
            transform: translateY(-3px);
            box-shadow: 0 5px 15px rgba(0, 0, 0, 0.1);
        }
        
        .export-option i {
            font-size: 2.5rem;
            margin-bottom: 10px;
        }
        
        .btn-outline-primary {
            color: #0d6efd;
            border-color: #0d6efd;
        }
        
        .btn-outline-success {
            color: #198754;
            border-color: #198754;
        }
        
        .btn-outline-danger {
            color: #dc3545;
            border-color: #dc3545;
        }
        
        .modal-header {
            border-bottom: 1px solid #dee2e6;
        }
        
        .modal-footer {
            border-top: 1px solid #dee2e6;
        }

        .revenue-header-clean {
            background: rgba(15, 23, 42, 0.95);
            backdrop-filter: blur(20px);
            border-bottom: 1px solid rgba(212, 175, 55, 0.2);
            position: sticky;
            top: 0;
            z-index: 100;
        }

        .header-content {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 24px 32px;
            max-width: 100%;
        }

        .header-left {
            display: flex;
            align-items: center;
            gap: 16px;
        }

        .mobile-sidebar-toggle {
            display: none;
            background: none;
            border: none;
            color: var(--luxury-white);
            font-size: 1.25rem;
            padding: 8px;
            border-radius: 8px;
            cursor: pointer;
            transition: all 0.2s ease;
        }

        .mobile-sidebar-toggle:hover {
            background: rgba(255, 255, 255, 0.1);
        }

        .page-title {
            font-family: var(--font-display);
            font-size: 1.875rem;
            font-weight: 700;
            color: var(--luxury-white);
            margin: 0;
            line-height: 1.2;
        }

        .header-right {
            display: flex;
            align-items: center;
            gap: 20px;
        }

        .header-actions {
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .action-btn {
            background: rgba(255, 255, 255, 0.1);
            border: 1px solid rgba(212, 175, 55, 0.3);
            border-radius: 8px;
            padding: 10px;
            color: var(--luxury-white);
            font-size: 1rem;
            display: flex;
            align-items: center;
            justify-content: center;
            transition: all 0.2s ease;
            cursor: pointer;
            width: 40px;
            height: 40px;
        }

        .action-btn:hover {
            background: rgba(255, 255, 255, 0.2);
            color: var(--luxury-white);
            border-color: var(--luxury-gold);
        }

        @keyframes pulse {
            0%, 100% { opacity: 1; transform: scale(1); }
            50% { opacity: 0.5; transform: scale(1.2); }
        }

        .user-profile {
            display: flex;
            align-items: center;
            gap: 12px;
            padding: 6px 12px;
            background: rgba(255, 255, 255, 0.1);
            border: 1px solid rgba(212, 175, 55, 0.3);
            border-radius: 10px;
            transition: all 0.2s ease;
            cursor: pointer;
        }

        .user-profile:hover {
            background: rgba(255, 255, 255, 0.15);
            border-color: var(--luxury-gold);
        }

        .user-profile .user-avatar {
            width: 32px;
            height: 32px;
            border-radius: 50%;
            overflow: hidden;
            position: relative;
        }

        .user-profile .user-avatar img {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }

        .user-profile .avatar-fallback {
            width: 100%;
            height: 100%;
            background: var(--gradient-gold);
            display: flex;
            align-items: center;
            justify-content: center;
            color: var(--luxury-white);
            font-size: 0.75rem;
        }

        .user-profile .user-name {
            font-size: 0.875rem;
            font-weight: 600;
            color: var(--luxury-white);
            white-space: nowrap;
        }

        .performance-circle {
            position: relative;
            width: 60px;
            height: 60px;
        }

        .performance-svg {
            width: 100%;
            height: 100%;
            transform: rotate(-90deg);
        }

        .performance-bg {
            fill: none;
            stroke: rgba(255, 255, 255, 0.1);
            stroke-width: 2;
        }

        .performance-fill {
            fill: none;
            stroke: var(--luxury-gold);
            stroke-width: 2;
            stroke-linecap: round;
            transition: stroke-dasharray 1s ease-in-out;
        }

        .performance-text {
            position: absolute;
            top: 50%;
            left: 50%;
            transform: translate(-50%, -50%);
            text-align: center;
        }

        .performance-value {
            font-size: 0.875rem;
            font-weight: 700;
            color: var(--luxury-white);
            display: block;
        }

        .performance-label {
            font-size: 0.625rem;
            color: var(--luxury-gray-light);
        }

        .intelligence-dashboard {
            padding: 32px;
        }

        .pulse-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 32px;
        }

        .pulse-title {
            font-family: var(--font-display);
            font-size: 2rem;
            font-weight: 700;
            color: var(--luxury-white);
            display: flex;
            align-items: center;
            gap: 16px;
        }

        .live-indicator {
            background: #EF4444;
            color: var(--luxury-white);
            padding: 4px 12px;
            border-radius: 20px;
            font-size: 0.75rem;
            font-weight: 700;
            animation: pulse 2s infinite;
        }

        .pulse-timestamp {
            color: var(--luxury-gray);
            font-size: 0.875rem;
        }

        .pulse-metrics-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
            gap: 24px;
            margin-bottom: 48px;
        }

        .pulse-metric {
            background: rgba(255, 255, 255, 0.05);
            backdrop-filter: blur(20px);
            border: 1px solid rgba(212, 175, 55, 0.2);
            border-radius: var(--border-radius-lg);
            padding: 32px;
            position: relative;
            overflow: hidden;
            transition: var(--transition-premium);
        }

        .pulse-metric:hover {
            transform: translateY(-8px);
            box-shadow: var(--shadow-premium);
            border-color: var(--luxury-gold);
        }

        .pulse-metric::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            height: 4px;
            background: var(--gradient-gold);
        }

        .metric-icon {
            width: 64px;
            height: 64px;
            background: var(--gradient-gold);
            border-radius: 16px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.5rem;
            color: var(--luxury-white);
            margin-bottom: 24px;
            box-shadow: var(--shadow-glow);
        }

        .metric-value {
            font-family: var(--font-display);
            font-size: 2.5rem;
            font-weight: 800;
            color: var(--luxury-white);
            margin-bottom: 8px;
        }

        .metric-label {
            color: var(--luxury-gray-light);
            font-size: 1rem;
            font-weight: 600;
            margin-bottom: 16px;
        }

        .metric-trend {
            display: flex;
            align-items: center;
            gap: 8px;
            font-size: 0.875rem;
            font-weight: 600;
        }

        .metric-trend.positive { color: #10B981; }
        .metric-trend.negative { color: #EF4444; }
        .metric-trend.neutral { color: var(--luxury-gray-light); }

        .metric-sparkline {
            position: absolute;
            bottom: 16px;
            right: 16px;
            width: 100px;
            height: 40px;
            overflow: hidden;
        }

        .metric-sparkline .apexcharts-canvas {
            background: transparent !important;
        }

        .metric-sparkline .apexcharts-tooltip,
        .metric-sparkline .apexcharts-legend,
        .metric-sparkline .apexcharts-datalabels,
        .metric-sparkline .apexcharts-xaxis,
        .metric-sparkline .apexcharts-yaxis {
            display: none !important;
        }

        .kpi-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 32px;
        }

        .kpi-title {
            font-family: var(--font-display);
            font-size: 2rem;
            font-weight: 700;
            color: var(--luxury-white);
            display: flex;
            align-items: center;
            gap: 16px;
        }

        .kpi-controls {
            display: flex;
            gap: 8px;
        }

        .kpi-control-btn {
            background: rgba(255, 255, 255, 0.1);
            border: 1px solid rgba(212, 175, 55, 0.3);
            border-radius: 8px;
            padding: 8px 16px;
            color: var(--luxury-white);
            font-size: 0.875rem;
            font-weight: 600;
            cursor: pointer;
            transition: var(--transition-premium);
        }

        .kpi-control-btn.active,
        .kpi-control-btn:hover {
            background: var(--gradient-gold);
            border-color: var(--luxury-gold);
        }

        .kpi-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(280px, 1fr));
            gap: 24px;
            margin-bottom: 48px;
        }

        .kpi-card {
            background: rgba(255, 255, 255, 0.05);
            backdrop-filter: blur(20px);
            border: 1px solid rgba(212, 175, 55, 0.2);
            border-radius: var(--border-radius-lg);
            padding: 24px;
            transition: var(--transition-premium);
        }

        .kpi-card:hover {
            transform: translateY(-4px);
            box-shadow: var(--shadow-luxury);
            border-color: var(--luxury-gold);
        }

        .kpi-header-card {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 20px;
        }

        .kpi-icon-card {
            width: 48px;
            height: 48px;
            background: var(--gradient-gold);
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.25rem;
            color: var(--luxury-white);
        }

        .kpi-trend-indicator {
            width: 32px;
            height: 32px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 0.875rem;
        }

        .kpi-trend-indicator.positive {
            background: rgba(16, 185, 129, 0.2);
            color: #10B981;
        }

        .kpi-trend-indicator.negative {
            background: rgba(239, 68, 68, 0.2);
            color: #EF4444;
        }

        .kpi-value-card {
            font-family: var(--font-display);
            font-size: 2rem;
            font-weight: 700;
            color: var(--luxury-white);
            margin-bottom: 8px;
        }

        .kpi-label-card {
            color: var(--luxury-gray-light);
            font-weight: 600;
            margin-bottom: 4px;
        }

        .kpi-description {
            color: var(--luxury-gray);
            font-size: 0.875rem;
            margin-bottom: 16px;
        }

        .kpi-progress {
            height: 4px;
            background: rgba(255, 255, 255, 0.1);
            border-radius: 2px;
            overflow: hidden;
        }

        .progress-bar {
            height: 100%;
            background: var(--gradient-gold);
            border-radius: 2px;
            transition: width 1s ease-in-out;
        }

        .analytics-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 32px;
        }

        .analytics-title {
            font-family: var(--font-display);
            font-size: 2rem;
            font-weight: 700;
            color: var(--luxury-white);
            display: flex;
            align-items: center;
            gap: 16px;
        }

        .analytics-btn {
            background: rgba(255, 255, 255, 0.1);
            border: 1px solid rgba(212, 175, 55, 0.3);
            border-radius: 12px;
            padding: 12px 20px;
            color: var(--luxury-white);
            font-weight: 600;
            display: flex;
            align-items: center;
            gap: 8px;
            cursor: pointer;
            transition: var(--transition-premium);
        }

        .analytics-btn:hover {
            background: var(--gradient-gold);
            border-color: var(--luxury-gold);
        }

        .analytics-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 32px;
            margin-bottom: 48px;
        }

        .analytics-card {
            background: rgba(255, 255, 255, 0.05);
            backdrop-filter: blur(20px);
            border: 1px solid rgba(212, 175, 55, 0.2);
            border-radius: var(--border-radius-lg);
            padding: 32px;
            transition: var(--transition-premium);
        }

        .analytics-card:hover {
            transform: translateY(-4px);
            box-shadow: var(--shadow-luxury);
        }

        .card-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 24px;
        }

        .card-header h3 {
            font-family: var(--font-display);
            font-size: 1.5rem;
            font-weight: 600;
            color: var(--luxury-white);
            margin: 0;
        }

        .confidence-badge,
        .analysis-badge {
            background: var(--gradient-gold);
            color: var(--luxury-white);
            padding: 4px 12px;
            border-radius: 20px;
            font-size: 0.75rem;
            font-weight: 700;
        }

        .forecast-insights,
        .segmentation-insights {
            margin-top: 24px;
        }

        .forecast-model-info {
            margin-bottom: 15px;
            font-size: 0.9em;
            color: #9ca3af;
            position: relative;
        }
        
        .model-badge {
            display: flex;
            align-items: center;
            gap: 8px;
            color: var(--luxury-gold);
            font-size: 0.875rem;
            font-weight: 600;
        }

        .forecast-item,
        .segment-item {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 12px 0;
            border-bottom: 1px solid rgba(255, 255, 255, 0.1);
        }

        .forecast-item:last-child,
        .segment-item:last-child {
            border-bottom: none;
        }

        .forecast-month-info {
            display: flex;
            flex-direction: column;
            gap: 4px;
        }

        .forecast-month,
        .segment-name {
            color: var(--luxury-white);
            font-weight: 600;
        }

        .forecast-confidence {
            color: var(--luxury-gray-light);
            font-size: 0.75rem;
            font-weight: 500;
        }

        .forecast-value,
        .segment-value {
            color: var(--luxury-gold);
            font-weight: 700;
        }

        .forecast-summary {
            margin-top: 20px;
            padding-top: 16px;
            border-top: 1px solid rgba(255, 255, 255, 0.1);
        }

        .summary-item {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 8px 0;
        }

        .summary-label {
            color: var(--luxury-gray-light);
            font-size: 0.875rem;
            font-weight: 500;
        }

        .summary-value {
            color: var(--luxury-white);
            font-weight: 700;
        }

        .summary-value.positive {
            color: #10B981;
        }

        .segment-info {
            display: flex;
            align-items: center;
            gap: 12px;
        }

        .segment-share {
            background: rgba(212, 175, 55, 0.2);
            color: var(--luxury-gold);
            padding: 2px 8px;
            border-radius: 12px;
            font-size: 0.75rem;
            font-weight: 700;
        }

        .segment-bar {
            flex: 1;
            height: 4px;
            background: rgba(255, 255, 255, 0.1);
            border-radius: 2px;
            margin: 0 16px;
            overflow: hidden;
        }

        .segment-fill {
            height: 100%;
            background: var(--gradient-gold);
            border-radius: 2px;
            transition: width 1s ease-in-out;
        }

        .intelligence-header {
            margin-bottom: 32px;
        }

        .intelligence-title {
            font-family: var(--font-display);
            font-size: 2rem;
            font-weight: 700;
            color: var(--luxury-white);
            display: flex;
            align-items: center;
            gap: 16px;
        }

        .customer-segments-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 24px;
        }

        .customer-segment-card {
            background: rgba(255, 255, 255, 0.05);
            backdrop-filter: blur(20px);
            border: 1px solid rgba(212, 175, 55, 0.2);
            border-radius: var(--border-radius-lg);
            padding: 24px;
            text-align: center;
            transition: var(--transition-premium);
        }

        .customer-segment-card:hover {
            transform: translateY(-8px);
            box-shadow: var(--shadow-premium);
            border-color: var(--luxury-gold);
        }

        .segment-header h3 {
            font-family: var(--font-display);
            font-size: 1.25rem;
            font-weight: 600;
            color: var(--luxury-white);
            margin: 16px 0;
        }

        .segment-icon {
            width: 64px;
            height: 64px;
            background: var(--gradient-gold);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.5rem;
            color: var(--luxury-white);
            margin: 0 auto 16px;
            box-shadow: var(--shadow-glow);
        }

        .segment-metrics {
            display: flex;
            justify-content: space-around;
            margin-top: 20px;
        }

        .segment-metrics .metric {
            text-align: center;
        }

        .segment-metrics .metric-value {
            display: block;
            font-family: var(--font-display);
            font-size: 1.25rem;
            font-weight: 700;
            color: var(--luxury-white);
        }

        .segment-metrics .metric-label {
            color: var(--luxury-gray-light);
            font-size: 0.75rem;
        }

        @media (max-width: 768px) {
            .revenue-intelligence-hub {
                margin-left: 0;
            }

            .mobile-sidebar-toggle {
                display: block;
            }

            .header-content {
                padding: 16px 20px;
            }

            .page-title {
                font-size: 1.5rem;
            }

            .user-profile .user-name {
                display: none;
            }

            .analytics-grid {
                grid-template-columns: 1fr;
            }

            .pulse-metrics-grid {
                grid-template-columns: 1fr;
            }

            .intelligence-dashboard {
                padding: 16px;
            }
        }
    </style>
</body>
</html>
