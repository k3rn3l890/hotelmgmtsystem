<?php
// Set error reporting for development
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

// Start session if not already started
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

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

// Get export format (default to CSV)
$format = isset($_POST['format']) && in_array(strtolower($_POST['format']), ['csv', 'excel', 'pdf', 'json']) 
    ? strtolower($_POST['format']) 
    : 'csv';

// Get filters from POST data
$filters = [
    'date_range' => $_POST['date_range'] ?? 'month',
    'room_type' => $_POST['room_type'] ?? null,
    // Add other filters as needed
];

// Calculate date range based on filter
$endDate = new DateTime();
$startDate = clone $endDate;

switch ($filters['date_range']) {
    case 'week':
        $startDate->modify('-1 week');
        break;
    case 'month':
        $startDate->modify('-1 month');
        break;
    case 'quarter':
        $startDate->modify('-3 months');
        break;
    case 'year':
        $startDate->modify('-1 year');
        break;
    case 'all':
    default:
        $startDate = null; // All time
        break;
}

try {
    // Build the base query
    $query = "
        SELECT 
            b.booking_id,
            b.check_in_date,
            b.check_out_date,
            r.room_number,
            rc.category_name as room_type,
            b.total_amount,
            b.booking_status as status,
            b.booking_date,
            CONCAT(u.first_name, ' ', u.last_name) as guest_name,
            u.email as guest_email,
            b.adults,
            b.children,
            b.total_nights,
            b.room_rate,
            b.special_requests,
            b.confirmation_code
        FROM bookings b
        JOIN rooms r ON b.room_id = r.room_id
        JOIN room_categories rc ON r.category_id = rc.category_id
        LEFT JOIN users u ON b.user_id = u.user_id
        WHERE 1=1
    ";
    
    $params = [];
    
    // Add date filter if applicable
    if ($startDate) {
        $query .= " AND b.booking_date >= ?";
        $params[] = $startDate->format('Y-m-d');
    }
    
    // Add room type filter if specified
    if (!empty($filters['room_type'])) {
        $query .= " AND r.category_id = ?";
        $params[] = $filters['room_type'];
    }
    
    // Order by booking date (newest first)
    $query .= " ORDER BY b.booking_date DESC, b.booking_id DESC";
    
    // Execute the query
    $stmt = $pdo->prepare($query);
    $stmt->execute($params);
    $bookings = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Generate filename with timestamp
    $timestamp = date('Y-m-d_His');
    $filename = "revenue_export_{$timestamp}";
    
    // Set headers based on format
    switch ($format) {
        case 'json':
            header('Content-Type: application/json');
            header("Content-Disposition: attachment; filename=\"{$filename}.json\"");
            echo json_encode([
                'success' => true,
                'data' => $bookings,
                'meta' => [
                    'exported_at' => date('Y-m-d H:i:s'),
                    'record_count' => count($bookings),
                    'filters' => $filters
                ]
            ], JSON_PRETTY_PRINT);
            break;
            
        case 'excel':
            // For Excel, we'll use CSV with .xls extension for better compatibility
            header('Content-Type: application/vnd.ms-excel');
            header("Content-Disposition: attachment; filename=\"{$filename}.xls\"");
            header('Pragma: no-cache');
            header('Expires: 0');
            
            $output = fopen('php://output', 'w');
            fputs($output, "\xEF\xBB\xBF"); // UTF-8 BOM
            
            if (!empty($bookings)) {
                $headers = array_keys($bookings[0]);
                fputcsv($output, $headers, "\t"); // Tab delimiter for Excel
                
                foreach ($bookings as $row) {
                    fputcsv($output, $row, "\t");
                }
            } else {
                fputcsv($output, ['No data available for the selected filters.'], "\t");
            }
            
            fclose($output);
            break;
            
        case 'pdf':
            // For PDF, we'll generate a simple HTML table that can be printed to PDF
            header('Content-Type: application/pdf');
            header("Content-Disposition: attachment; filename=\"{$filename}.pdf\"");
            
            // Create a simple HTML table
            $html = '<html><head><title>Revenue Export</title><style>
                body { font-family: Arial, sans-serif; font-size: 10pt; }
                table { width: 100%; border-collapse: collapse; }
                th { background-color: #f2f2f2; text-align: left; padding: 8px; border: 1px solid #ddd; }
                td { padding: 6px; border: 1px solid #ddd; }
                .header { text-align: center; margin-bottom: 15px; }
            </style></head><body>';
            
            $html .= '<div class="header"><h2>Revenue Export</h2>';
            $html .= '<p>Exported on: ' . date('Y-m-d H:i:s') . '</p></div>';
            
            if (!empty($bookings)) {
                $html .= '<table><tr>';
                $headers = array_keys($bookings[0]);
                
                // Add headers
                foreach ($headers as $header) {
                    $html .= '<th>' . htmlspecialchars($header) . '</th>';
                }
                $html .= '</tr>';
                
                // Add data rows
                foreach ($bookings as $row) {
                    $html .= '<tr>';
                    foreach ($row as $cell) {
                        $html .= '<td>' . htmlspecialchars($cell) . '</td>';
                    }
                    $html .= '</tr>';
                }
                $html .= '</table>';
            } else {
                $html .= '<p>No data available for the selected filters.</p>';
            }
            
            $html .= '</body></html>';
            
            // Require TCPDF library if available, otherwise output HTML
            $tcpdfPath = __DIR__ . '/../../../vendor/tecnickcom/tcpdf/tcpdf.php';
            if (file_exists($tcpdfPath)) {
                require_once($tcpdfPath);
                
                $pdf = new TCPDF(PDF_PAGE_ORIENTATION, PDF_UNIT, PDF_PAGE_FORMAT, true, 'UTF-8', false);
                $pdf->SetCreator(PDF_CREATOR);
                $pdf->SetAuthor('Evita Hotel');
                $pdf->SetTitle('Revenue Export');
                $pdf->setPrintHeader(false);
                $pdf->setPrintFooter(false);
                $pdf->AddPage();
                $pdf->writeHTML($html, true, false, true, false, '');
                $pdf->Output("{$filename}.pdf", 'D');
            } else {
                // If TCPDF is not available, output HTML with instructions
                header('Content-Type: text/html');
                header("Content-Disposition: attachment; filename=\"{$filename}.html\"");
                echo $html;
            }
            break;
            
        case 'csv':
        default:
            header('Content-Type: text/csv; charset=UTF-8');
            header("Content-Disposition: attachment; filename=\"{$filename}.csv\"");
            header('Pragma: no-cache');
            header('Expires: 0');
            
            $output = fopen('php://output', 'w');
            fputs($output, "\xEF\xBB\xBF"); // UTF-8 BOM
            
            if (!empty($bookings)) {
                $headers = array_keys($bookings[0]);
                fputcsv($output, $headers);
                
                foreach ($bookings as $row) {
                    fputcsv($output, $row);
                }
            } else {
                fputcsv($output, ['No data available for the selected filters.']);
            }
            
            fclose($output);
    }
    
} catch (Exception $e) {
    // Log the error
    error_log("Export Error: " . $e->getMessage());
    
    // Return JSON error response
    if (!headers_sent()) {
        header('Content-Type: application/json');
        http_response_code(500);
    }
    
    echo json_encode([
        'success' => false,
        'message' => 'An error occurred while generating the export.',
        'error' => $e->getMessage()
    ]);
}
?>
