<?php
session_start();
require_once '../../config/database.php';

header('Content-Type: application/json');

$diagnostic = [
    'timestamp' => date('Y-m-d H:i:s'),
    'session_info' => [],
    'database_info' => [],
    'rooms_info' => [],
    'test_results' => []
];

// 1. Session Information
$diagnostic['session_info'] = [
    'session_started' => session_status() === PHP_SESSION_ACTIVE,
    'user_id' => $_SESSION['user_id'] ?? null,
    'user_type' => $_SESSION['user_type'] ?? null,
    'role' => $_SESSION['role'] ?? null,
    'user_role' => $_SESSION['user_role'] ?? null,
    'all_session_vars' => $_SESSION
];

// 2. Database Connection Test
try {
    $database = new Database();
    $pdo = $database->getConnection();
    
    if ($pdo) {
        $diagnostic['database_info']['connection'] = 'success';
        
        // Test basic query
        $version = $pdo->query("SELECT VERSION() as version")->fetch();
        $diagnostic['database_info']['mysql_version'] = $version['version'];
        
        // Check tables
        $tables = $pdo->query("SHOW TABLES")->fetchAll(PDO::FETCH_COLUMN);
        $diagnostic['database_info']['tables'] = $tables;
        $diagnostic['database_info']['rooms_table_exists'] = in_array('rooms', $tables);
        
        if (in_array('rooms', $tables)) {
            // Get rooms table structure
            $columns = $pdo->query("DESCRIBE rooms")->fetchAll();
            $diagnostic['rooms_info']['structure'] = $columns;
            
            // Count rooms
            $count = $pdo->query("SELECT COUNT(*) as total FROM rooms")->fetch();
            $diagnostic['rooms_info']['total_count'] = $count['total'];
            
            // Get sample rooms
            if ($count['total'] > 0) {
                $rooms = $pdo->query("SELECT room_id, room_number, maintenance_status FROM rooms LIMIT 3")->fetchAll();
                $diagnostic['rooms_info']['sample_rooms'] = $rooms;
                
                // Test update on first room
                if (!empty($rooms)) {
                    $test_room = $rooms[0];
                    $room_id = $test_room['room_id'];
                    $current_status = $test_room['maintenance_status'];
                    
                    // Determine new status for test
                    $test_status = ($current_status === 'available') ? 'maintenance' : 'available';
                    
                    try {
                        // Test update
                        $stmt = $pdo->prepare("UPDATE rooms SET maintenance_status = ? WHERE room_id = ?");
                        $result = $stmt->execute([$test_status, $room_id]);
                        $affected = $stmt->rowCount();
                        
                        // Verify update
                        $verify = $pdo->prepare("SELECT maintenance_status FROM rooms WHERE room_id = ?");
                        $verify->execute([$room_id]);
                        $new_status = $verify->fetch()['maintenance_status'];
                        
                        // Revert back
                        $revert = $pdo->prepare("UPDATE rooms SET maintenance_status = ? WHERE room_id = ?");
                        $revert->execute([$current_status, $room_id]);
                        
                        $diagnostic['test_results']['update_test'] = [
                            'success' => true,
                            'room_id' => $room_id,
                            'original_status' => $current_status,
                            'test_status' => $test_status,
                            'update_result' => $result,
                            'affected_rows' => $affected,
                            'verified_status' => $new_status,
                            'status_changed' => ($new_status === $test_status),
                            'reverted' => true
                        ];
                        
                    } catch (Exception $e) {
                        $diagnostic['test_results']['update_test'] = [
                            'success' => false,
                            'error' => $e->getMessage()
                        ];
                    }
                }
            }
        }
        
    } else {
        $diagnostic['database_info']['connection'] = 'failed - no PDO object';
    }
    
} catch (Exception $e) {
    $diagnostic['database_info']['connection'] = 'failed';
    $diagnostic['database_info']['error'] = $e->getMessage();
}

// 3. Authentication Test
$diagnostic['auth_test'] = [
    'user_logged_in' => isset($_SESSION['user_id']),
    'is_admin' => false
];

if (isset($_SESSION['user_id'])) {
    $user_type = $_SESSION['user_type'] ?? $_SESSION['role'] ?? $_SESSION['user_role'] ?? 'guest';
    $diagnostic['auth_test']['user_type'] = $user_type;
    $diagnostic['auth_test']['is_admin'] = ($user_type === 'admin');
}

echo json_encode($diagnostic, JSON_PRETTY_PRINT);
?>
