<?php
/**
 * Admin Notifications API Endpoint
 * Handles AJAX requests for notifications, messages, and quick actions
 */

require_once '../../config/config.php';

// Ensure admin access
if (!isAdmin()) {
    http_response_code(403);
    echo json_encode(['error' => 'Access denied']);
    exit();
}

// Set JSON header
header('Content-Type: application/json');

// Get request method and action
$method = $_SERVER['REQUEST_METHOD'];
$action = $_GET['action'] ?? '';

try {
    switch ($action) {
        case 'get_notifications':
            // Get notifications from database
            $query = "SELECT n.*, u.first_name, u.last_name 
                     FROM notifications n 
                     LEFT JOIN users u ON n.user_id = u.user_id 
                     WHERE n.admin_notification = 1 
                     ORDER BY n.created_at DESC 
                     LIMIT 15";
            
            $notifications = [];
            $result = executeQuery($query);
            
            while ($row = $result->fetch(PDO::FETCH_ASSOC)) {
                $notifications[] = [
                    'id' => $row['notification_id'],
                    'type' => $row['type'],
                    'title' => $row['title'],
                    'message' => $row['message'],
                    'reference_id' => $row['reference_id'],
                    'is_read' => (bool)$row['is_read'],
                    'created_at' => $row['created_at'],
                    'user_name' => $row['first_name'] ? $row['first_name'] . ' ' . $row['last_name'] : 'System'
                ];
            }
            
            // Get unread count
            $countQuery = "SELECT COUNT(*) as count 
                          FROM notifications 
                          WHERE admin_notification = 1 
                          AND is_read = 0";
            $countResult = fetchOne($countQuery);
            $count = $countResult['count'] ?? 0;

            echo json_encode([
                'success' => true,
                'notifications' => $notifications,
                'count' => (int)$count,
                'timestamp' => time()
            ]);
            break;

        case 'get_messages':
            try {
                $messages = getAdminMessages(15);
                $count = getMessageCount();

                echo json_encode([
                    'success' => true,
                    'messages' => $messages,
                    'count' => $count,
                    'timestamp' => time()
                ]);
            } catch (Exception $e) {
                // Return empty data instead of sample data
                echo json_encode([
                    'success' => true,
                    'messages' => [],
                    'count' => 0,
                    'timestamp' => time(),
                    'debug' => 'No messages available: ' . $e->getMessage()
                ]);
            }
            break;
            
        case 'mark_notification_read':
            if ($method !== 'POST') {
                throw new Exception('Method not allowed');
            }
            
            $input = json_decode(file_get_contents('php://input'), true);
            $id = $input['id'] ?? 0;
            
            if (!$id) {
                throw new Exception('Missing notification ID');
            }
            
            $query = "UPDATE notifications SET is_read = 1 WHERE notification_id = ?";
            $success = executeQuery($query, [$id])->rowCount() > 0;
            
            echo json_encode([
                'success' => $success,
                'message' => $success ? 'Notification marked as read' : 'Failed to update notification'
            ]);
            break;
            
        case 'mark_all_read':
            if ($method !== 'POST') {
                throw new Exception('Method not allowed');
            }
            
            $query = "UPDATE notifications SET is_read = 1 WHERE admin_notification = 1";
            $success = executeQuery($query)->rowCount() > 0;
            
            echo json_encode([
                'success' => $success,
                'message' => $success ? 'All notifications marked as read' : 'No notifications to update'
            ]);
            break;
            
        case 'get_quick_stats':
            // Get quick statistics for dashboard widgets
            $stats = [
                'pending_bookings' => fetchOne("SELECT COUNT(*) as count FROM bookings WHERE booking_status = 'pending'")['count'] ?? 0,
                'unread_reviews' => fetchOne("SELECT COUNT(*) as count FROM reviews WHERE is_approved = 0")['count'] ?? 0,
                'today_checkins' => fetchOne("SELECT COUNT(*) as count FROM bookings WHERE check_in_date = CURDATE() AND booking_status = 'confirmed'")['count'] ?? 0,
                'today_checkouts' => fetchOne("SELECT COUNT(*) as count FROM bookings WHERE check_out_date = CURDATE() AND booking_status = 'confirmed'")['count'] ?? 0,
                'available_rooms' => fetchOne("SELECT COUNT(*) as count FROM rooms WHERE maintenance_status = 'available'")['count'] ?? 0,
                'total_revenue_today' => fetchOne("SELECT COALESCE(SUM(payment_amount), 0) as total FROM payments WHERE DATE(payment_date) = CURDATE() AND payment_status = 'completed'")['total'] ?? 0
            ];
            
            echo json_encode([
                'success' => true,
                'stats' => $stats,
                'timestamp' => time()
            ]);
            break;
            
        case 'toggle_setting':
            if ($method !== 'POST') {
                throw new Exception('Method not allowed');
            }
            
            $input = json_decode(file_get_contents('php://input'), true);
            $setting = $input['setting'] ?? '';
            $value = $input['value'] ?? false;
            
            // Handle quick settings toggles
            $validSettings = ['maintenance_mode', 'auto_confirm_bookings', 'email_notifications', 'sms_notifications'];
            
            if (!in_array($setting, $validSettings)) {
                throw new Exception('Invalid setting');
            }
            
            // Update or insert setting
            $sql = "INSERT INTO hotel_settings (setting_key, setting_value) VALUES (?, ?) 
                    ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)";
            $success = executeQuery($sql, [$setting, $value ? '1' : '0']);
            
            echo json_encode([
                'success' => $success,
                'message' => $success ? 'Setting updated successfully' : 'Failed to update setting'
            ]);
            break;
            
        case 'get_settings':
            $settings = fetchAll("SELECT setting_key, setting_value FROM hotel_settings WHERE setting_key IN ('maintenance_mode', 'auto_confirm_bookings', 'email_notifications', 'sms_notifications')");
            
            $settingsArray = [];
            foreach ($settings as $setting) {
                $settingsArray[$setting['setting_key']] = (bool)$setting['setting_value'];
            }
            
            echo json_encode([
                'success' => true,
                'settings' => $settingsArray
            ]);
            break;
            
        case 'search_guests':
            $query = $_GET['q'] ?? '';
            if (strlen($query) < 2) {
                echo json_encode(['success' => true, 'results' => []]);
                break;
            }
            
            $sql = "SELECT user_id, first_name, last_name, email, phone 
                    FROM users 
                    WHERE user_type = 'guest' 
                    AND (first_name LIKE ? OR last_name LIKE ? OR email LIKE ?)
                    LIMIT 10";
            $searchTerm = "%{$query}%";
            $results = fetchAll($sql, [$searchTerm, $searchTerm, $searchTerm]);
            
            echo json_encode([
                'success' => true,
                'results' => $results
            ]);
            break;
            
        default:
            throw new Exception('Invalid action');
    }
    
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'error' => $e->getMessage()
    ]);
}


?>
