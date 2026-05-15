<?php
require_once '../config/config.php';
requireAdmin();

// Get database connection
$pdo = getDbConnection();
if (!$pdo) {
    header('HTTP/1.1 500 Internal Server Error');
    die('Database connection failed');
}

// Get request parameters
$report_type = $_GET['type'] ?? 'overview';
$date_range = (int)($_GET['range'] ?? 30);
$export_format = strtolower($_GET['format'] ?? 'pdf');

// Validate export format
$allowed_formats = ['pdf', 'excel', 'csv', 'json'];
if (!in_array($export_format, $allowed_formats)) {
    die('Invalid export format');
}

// Set date range
$end_date = date('Y-m-d');
$start_date = date('Y-m-d', strtotime("-$date_range days"));

/**
 * Fetch report data from database
 * 
 * @param string $report_type Type of report to generate
 * @param string $start_date Start date in Y-m-d format
 * @param string $end_date End date in Y-m-d format
 * @return array Report data
 */
function fetchReportData($report_type, $start_date, $end_date) {
    global $pdo;
    
    if (!$pdo) {
        throw new Exception('Database connection not available');
    }
    
    switch ($report_type) {
        case 'revenue':
            $sql = "SELECT 
                        DATE(booking_date) as date,
                        COUNT(*) as total_bookings,
                        SUM(total_amount) as total_revenue,
                        COUNT(DISTINCT user_id) as unique_guests
                    FROM bookings 
                    WHERE booking_date BETWEEN :start_date AND :end_date
                    AND booking_status IN ('confirmed', 'checked_in', 'checked_out')
                    GROUP BY DATE(booking_date)
                    ORDER BY date DESC";
            break;
            
        case 'bookings':
            $sql = "SELECT 
                        b.booking_id,
                        b.booking_reference,
                        u.first_name,
                        u.last_name,
                        u.email,
                        r.room_number,
                        rc.category_name,
                        b.check_in_date,
                        b.check_out_date,
                        b.total_amount,
                        b.booking_status
                    FROM bookings b
                    JOIN users u ON b.user_id = u.user_id
                    JOIN rooms r ON b.room_id = r.room_id
                    JOIN room_categories rc ON r.category_id = rc.category_id
                    WHERE b.booking_date BETWEEN :start_date AND :end_date
                    ORDER BY b.booking_date DESC";
            break;
            
        case 'guests':
            $sql = "SELECT 
                        u.user_id,
                        CONCAT(u.first_name, ' ', u.last_name) as guest_name,
                        u.email,
                        u.phone,
                        u.created_at as registration_date,
                        COUNT(b.booking_id) as total_bookings,
                        SUM(b.total_amount) as total_spent,
                        MAX(b.booking_date) as last_booking_date
                    FROM users u
                    LEFT JOIN bookings b ON u.user_id = b.user_id
                    WHERE (b.booking_date IS NULL OR b.booking_date BETWEEN :start_date AND :end_date)
                    GROUP BY u.user_id
                    ORDER BY total_spent DESC";
            break;
            
        case 'occupancy':
        default:
            $sql = "SELECT 
                        DATE(check_in_date) as date,
                        COUNT(*) as occupied_rooms,
                        (SELECT COUNT(*) FROM rooms WHERE is_available = 1) as total_rooms,
                        ROUND((COUNT(*) / (SELECT COUNT(*) FROM rooms WHERE is_available = 1)) * 100, 2) as occupancy_rate
                    FROM bookings 
                    WHERE check_in_date BETWEEN :start_date AND :end_date
                    AND booking_status IN ('confirmed', 'checked_in', 'checked_out')
                    GROUP BY DATE(check_in_date)
                    ORDER BY date DESC";
    }
    
    try {
        $stmt = $pdo->prepare($sql);
        $params = [
            ':start_date' => $start_date . ' 00:00:00',
            ':end_date' => $end_date . ' 23:59:59'
        ];
        
        if (!$stmt) {
            throw new Exception('Failed to prepare SQL statement');
        }
        
        $stmt->execute($params);
        
        if ($stmt->errorCode() !== '00000') {
            $error = $stmt->errorInfo();
            throw new Exception('Database error: ' . $error[2]);
        }
        
        $result = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        if ($result === false) {
            return [];
        }
        
        return $result;
        
    } catch (PDOException $e) {
        error_log('Database error in fetchReportData: ' . $e->getMessage());
        throw new Exception('Failed to fetch report data: ' . $e->getMessage());
    } catch (Exception $e) {
        error_log('Error in fetchReportData: ' . $e->getMessage());
        throw $e;
    }
}

// Get report data
try {
    $report_data = fetchReportData($report_type, $start_date, $end_date);
    
    // Generate filename with timestamp
    $timestamp = date('Y-m-d_His');
    $filename = 'report_' . $report_type . '_' . $timestamp . '.' . $export_format;
    
    // Sanitize filename
    $filename = preg_replace('/[^a-zA-Z0-9._-]/', '_', $filename);
    
} catch (Exception $e) {
    // Log the error
    error_log('Report generation failed: ' . $e->getMessage());
    
    // Return error response
    if ($export_format === 'json') {
        header('Content-Type: application/json');
        echo json_encode([
            'status' => 'error',
            'message' => 'Failed to generate report: ' . $e->getMessage()
        ]);
    } else {
        header('Content-Type: text/plain');
        echo 'Error: Failed to generate report. ' . $e->getMessage();
    }
    exit(1);
}

// Export based on format
switch ($export_format) {
    case 'pdf':
        // For PDF, we'll generate HTML and use a library to convert to PDF
        // For now, we'll output as HTML for demonstration
        header('Content-Type: text/html');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        
        // Simple HTML output - in a real app, you'd use a proper PDF library
        echo "<h1>Report: " . ucfirst($report_type) . "</h1>";
        echo "<p>Date Range: $start_date to $end_date</p>";
        echo "<p>Generated on: " . date('Y-m-d H:i:s') . "</p>";
        echo "<p>Note: This is a placeholder. In a production environment, you would use a PDF library like TCPDF, mPDF, or Dompdf to generate a proper PDF file.</p>";
        break;
        
    case 'excel':
        header('Content-Type: application/vnd.ms-excel');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        
        // Output Excel headers
        if (!empty($report_data)) {
            $headers = array_keys($report_data[0]);
            echo implode("\t", $headers) . "\n";
            
            // Output data rows
            foreach ($report_data as $row) {
                echo implode("\t", array_values($row)) . "\n";
            }
        }
        break;
        
    case 'csv':
        header('Content-Type: text/csv');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        
        // Open output stream
        $output = fopen('php://output', 'w');
        
        // Output CSV headers
        if (!empty($report_data)) {
            $headers = array_keys($report_data[0]);
            fputcsv($output, $headers);
            
            // Output data rows
            foreach ($report_data as $row) {
                fputcsv($output, $row);
            }
        }
        
        fclose($output);
        break;
        
    case 'json':
    default:
        header('Content-Type: application/json');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        echo json_encode([
            'status' => 'success',
            'report_type' => $report_type,
            'date_range' => [
                'start' => $start_date,
                'end' => $end_date,
                'days' => $date_range
            ],
            'generated_at' => date('Y-m-d H:i:s'),
            'data' => $report_data
        ], JSON_PRETTY_PRINT);
}

exit;
