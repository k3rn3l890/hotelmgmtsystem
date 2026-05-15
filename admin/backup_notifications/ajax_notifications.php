<?php
require_once '../../config/config.php';
require_once '../../config/database.php';
requireLogin();
requireAdmin();

header('Content-Type: application/json');
$response = ['success' => false, 'message' => ''];

// Get the request method and data
$method = $_SERVER['REQUEST_METHOD'];
$input = json_decode(file_get_contents('php://input'), true);

// Database connection
$db = new Database();
$conn = $db->getConnection();

try {
    switch ($method) {
        case 'GET':
            // Get notifications with pagination
            $page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
            $limit = isset($_GET['limit']) ? (int)$_GET['limit'] : 10;
            $type = isset($_GET['type']) ? $_GET['type'] : null;
            $offset = ($page - 1) * $limit;
            
            // Build query
            $params = [];
            $where = "WHERE admin_notification = 1";
            
            if ($type && in_array($type, ['booking', 'payment', 'review', 'maintenance', 'system', 'other'])) {
                $where .= " AND type = :type";
                $params[':type'] = $type;
            }
            
            // Get total count
            $countStmt = $conn->prepare("SELECT COUNT(*) as total FROM notifications $where");
            foreach ($params as $key => $value) {
                $countStmt->bindValue($key, $value);
            }
            $countStmt->execute();
            $total = $countStmt->fetch(PDO::FETCH_ASSOC)['total'];
            
            // Get paginated results
            $query = "SELECT * FROM $where ORDER BY created_at DESC LIMIT :limit OFFSET :offset";
            $stmt = $conn->prepare($query);
            
            foreach ($params as $key => $value) {
                $stmt->bindValue($key, $value);
            }
            $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
            $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
            $stmt->execute();
            
            $notifications = $stmt->fetchAll(PDO::FETCH_ASSOC);
            
            // Format timestamps
            foreach ($notifications as &$notification) {
                $notification['time_ago'] = timeAgo($notification['created_at']);
                $notification['is_read'] = (bool)$notification['is_read'];
            }
            
            $response = [
                'success' => true,
                'data' => $notifications,
                'pagination' => [
                    'total' => $total,
                    'page' => $page,
                    'limit' => $limit,
                    'pages' => ceil($total / $limit)
                ]
            ];
            break;
            
        case 'POST':
            // Mark notifications as read
            if (isset($input['action'])) {
                if ($input['action'] === 'mark_all_read') {
                    $stmt = $conn->prepare("UPDATE notifications SET is_read = 1 WHERE admin_notification = 1");
                    $stmt->execute();
                    $response = ['success' => true, 'message' => 'All notifications marked as read'];
                } elseif ($input['action'] === 'mark_read' && !empty($input['id'])) {
                    $stmt = $conn->prepare("UPDATE notifications SET is_read = 1 WHERE notification_id = :id AND admin_notification = 1");
                    $stmt->execute([':id' => $input['id']]);
                    $response = ['success' => true, 'message' => 'Notification marked as read'];
                } elseif ($input['action'] === 'delete' && !empty($input['id'])) {
                    $stmt = $conn->prepare("DELETE FROM notifications WHERE notification_id = :id AND admin_notification = 1");
                    $stmt->execute([':id' => $input['id']]);
                    $response = ['success' => true, 'message' => 'Notification deleted'];
                } elseif ($input['action'] === 'clear_all') {
                    $stmt = $conn->prepare("DELETE FROM notifications WHERE admin_notification = 1");
                    $stmt->execute();
                    $response = ['success' => true, 'message' => 'All notifications cleared'];
                }
            }
            break;
            
        default:
            $response['message'] = 'Method not allowed';
            http_response_code(405);
            break;
    }
} catch (PDOException $e) {
    http_response_code(500);
    $response['message'] = 'Database error: ' . $e->getMessage();
}

echo json_encode($response);

/**
 * Format timestamp as time ago
 */
function timeAgo($time) {
    $time = strtotime($time);
    $time_difference = time() - $time;
    
    if ($time_difference < 60) {
        return 'just now';
    }
    
    $condition = [
        12 * 30 * 24 * 60 * 60  =>  'year',
        30 * 24 * 60 * 60        =>  'month',
        24 * 60 * 60              =>  'day',
        60 * 60                   =>  'hour',
        60                        =>  'minute',
        1                         =>  'second'
    ];
    
    foreach ($condition as $secs => $str) {
        $d = $time_difference / $secs;
        if ($d >= 1) {
            $t = round($d);
            return $t . ' ' . $str . ($t > 1 ? 's' : '') . ' ago';
        }
    }
}
