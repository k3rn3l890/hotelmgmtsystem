<?php
require_once 'config/config.php';

echo "=== Booking Cleanup Script ===\n\n";

// Get database connection
$pdo = getDbConnection();

try {
    // First, let's see what we have
    echo "Current booking statuses:\n";
    $stmt = $pdo->query("SELECT booking_status, COUNT(*) as count FROM bookings GROUP BY booking_status");
    $statuses = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    foreach ($statuses as $status) {
        echo "- {$status['booking_status']}: {$status['count']} bookings\n";
    }
    
    echo "\n";
    
    // Count bookings that will be deleted
    $stmt = $pdo->prepare("SELECT COUNT(*) as count FROM bookings WHERE booking_status != 'confirmed'");
    $stmt->execute();
    $toDelete = $stmt->fetch(PDO::FETCH_ASSOC)['count'];
    
    echo "Bookings to be deleted (non-confirmed): {$toDelete}\n";
    
    // Count confirmed bookings that will be kept
    $stmt = $pdo->prepare("SELECT COUNT(*) as count FROM bookings WHERE booking_status = 'confirmed'");
    $stmt->execute();
    $toKeep = $stmt->fetch(PDO::FETCH_ASSOC)['count'];
    
    echo "Bookings to be kept (confirmed): {$toKeep}\n\n";
    
    if ($toDelete > 0) {
        echo "Proceeding to delete non-confirmed bookings...\n";
        
        // Delete all bookings that are not confirmed
        $stmt = $pdo->prepare("DELETE FROM bookings WHERE booking_status != 'confirmed'");
        $stmt->execute();
        
        $deletedCount = $stmt->rowCount();
        echo "Successfully deleted {$deletedCount} non-confirmed bookings.\n\n";
        
        // Show final count
        $stmt = $pdo->query("SELECT COUNT(*) as count FROM bookings");
        $finalCount = $stmt->fetch(PDO::FETCH_ASSOC)['count'];
        echo "Final booking count: {$finalCount} (all confirmed)\n";
        
    } else {
        echo "No non-confirmed bookings to delete.\n";
    }
    
} catch (Exception $e) {
    echo "Error: " . $e->getMessage() . "\n";
}

echo "\n=== Cleanup Complete ===\n";
?> 