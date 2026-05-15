<?php
session_start();
require_once '../../config/database.php';

// Set JSON header
header('Content-Type: application/json');

try {
    // Initialize database connection
    $database = new Database();
    $pdo = $database->getConnection();

    if (!$pdo) {
        throw new Exception("Failed to establish database connection");
    }

    // Check if rooms table exists
    $tables_stmt = $pdo->prepare("SHOW TABLES LIKE 'rooms'");
    $tables_stmt->execute();
    $rooms_table_exists = $tables_stmt->rowCount() > 0;

    $result = [
        'success' => true,
        'database_connected' => true,
        'rooms_table_exists' => $rooms_table_exists,
        'columns' => [],
        'sample_rooms' => [],
        'session_info' => [
            'user_id' => $_SESSION['user_id'] ?? 'not set',
            'user_type' => $_SESSION['user_type'] ?? 'not set',
            'role' => $_SESSION['role'] ?? 'not set',
            'user_role' => $_SESSION['user_role'] ?? 'not set'
        ]
    ];

    if ($rooms_table_exists) {
        // Get table structure
        $columns_stmt = $pdo->prepare("DESCRIBE rooms");
        $columns_stmt->execute();
        $result['columns'] = $columns_stmt->fetchAll();

        // Get sample rooms
        $rooms_stmt = $pdo->prepare("SELECT room_id, room_number, maintenance_status FROM rooms LIMIT 5");
        $rooms_stmt->execute();
        $result['sample_rooms'] = $rooms_stmt->fetchAll();

        // Count total rooms
        $count_stmt = $pdo->prepare("SELECT COUNT(*) as total FROM rooms");
        $count_stmt->execute();
        $count_result = $count_stmt->fetch();
        $result['total_rooms'] = $count_result['total'];

        // Test a simple update query (without actually changing anything)
        try {
            $test_stmt = $pdo->prepare("SELECT room_id, maintenance_status FROM rooms WHERE room_id = ? LIMIT 1");
            $test_stmt->execute([1]);
            $test_room = $test_stmt->fetch();

            if ($test_room) {
                $result['test_room'] = $test_room;

                // Test if we can prepare an update statement
                $update_stmt = $pdo->prepare("UPDATE rooms SET maintenance_status = ? WHERE room_id = ?");
                $result['update_statement_prepared'] = true;

                // Test if updated_at column exists
                $has_updated_at_stmt = $pdo->prepare("SHOW COLUMNS FROM rooms LIKE 'updated_at'");
                $has_updated_at_stmt->execute();
                $result['has_updated_at_column'] = $has_updated_at_stmt->rowCount() > 0;
            }
        } catch (Exception $test_error) {
            $result['test_error'] = $test_error->getMessage();
        }
    }

    echo json_encode($result, JSON_PRETTY_PRINT);

} catch (PDOException $e) {
    echo json_encode([
        'success' => false,
        'error' => 'Database error: ' . $e->getMessage(),
        'code' => $e->getCode(),
        'file' => $e->getFile(),
        'line' => $e->getLine()
    ], JSON_PRETTY_PRINT);
} catch (Exception $e) {
    echo json_encode([
        'success' => false,
        'error' => 'Error: ' . $e->getMessage(),
        'file' => $e->getFile(),
        'line' => $e->getLine()
    ], JSON_PRETTY_PRINT);
}
?>
