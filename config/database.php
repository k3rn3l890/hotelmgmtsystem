<?php
/**
 * Database Configuration for Evita Hotel Booking System
 * XAMPP/MySQL Connection Settings
 */

class Database {
    private $host = 'localhost';
    private $db_name = 'evita_hotel';
    private $username = 'root';
    private $password = '';
    private $conn;

    public function getConnection() {
        $this->conn = null;
        
        try {
            $this->conn = new PDO(
                "mysql:host=" . $this->host . ";dbname=" . $this->db_name,
                $this->username,
                $this->password
            );
            $this->conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
            $this->conn->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
        } catch(PDOException $exception) {
            echo "Connection error: " . $exception->getMessage();
        }
        
        return $this->conn;
    }
}

// Global connection variable to maintain state
$GLOBALS['db_connection'] = null;

// Get shared database connection
function getDbConnection() {
    if ($GLOBALS['db_connection'] === null) {
        $database = new Database();
        $GLOBALS['db_connection'] = $database->getConnection();
    }
    return $GLOBALS['db_connection'];
}

// Database utility functions
function executeQuery($sql, $params = []) {
    $conn = getDbConnection();
    
    try {
        $stmt = $conn->prepare($sql);
        $stmt->execute($params);
        return $stmt;
    } catch(PDOException $e) {
        error_log("Database error: " . $e->getMessage());
        return false;
    }
}

function fetchOne($sql, $params = []) {
    $stmt = executeQuery($sql, $params);
    return $stmt ? $stmt->fetch() : false;
}

function fetchAll($sql, $params = []) {
    $stmt = executeQuery($sql, $params);
    return $stmt ? $stmt->fetchAll() : false;
}

function getLastInsertId() {
    $conn = getDbConnection();
    return $conn->lastInsertId();
}
?>
