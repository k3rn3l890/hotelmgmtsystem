<?php
session_start();
require_once '../config/config.php';
require_once '../config/database.php';

// Check if user is logged in and is admin
if (!isset($_SESSION['user_id']) || $_SESSION['user_type'] !== 'admin') {
    header('Location: ../auth/login.php');
    exit();
}

/**
 * Safe database query helper to prevent array offset errors
 */
function safeQuery($sql, $key = null, $default = 0) {
    $result = fetchOne($sql);
    if (!$result) {
        return $default;
    }
    return $key ? ($result[$key] ?? $default) : $result;
}

/**
 * Safe array query helper for multiple results
 */
function safeQueryAll($sql, $params = [], $default = []) {
    $result = fetchAll($sql, $params);
    return $result ?: $default;
}

$success_message = '';
$error_message = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['populate_rooms'])) {
    try {
        $pdo = (new Database())->getConnection();
        $pdo->beginTransaction();

        // First, check what columns exist in the rooms table
        $columns_result = $pdo->query("DESCRIBE rooms");
        $existing_columns = [];
        while ($row = $columns_result->fetch()) {
            $existing_columns[] = $row['Field'];
        }

        // First, check if room categories exist, if not create them
        $existing_categories = safeQuery("SELECT COUNT(*) as count FROM room_categories", 'count', 0);

        if ($existing_categories < 7) {
            // Insert enhanced room categories
            $categories = [
                ['Classic Room', 'Elegantly appointed rooms with modern amenities and city views', 180.00, 2, '["Free WiFi", "Air Conditioning", "Smart TV", "Private Bathroom", "Work Desk", "Coffee Machine", "Daily Housekeeping", "24/7 Room Service"]'],
                ['Superior Room', 'Spacious rooms with premium furnishings and enhanced amenities', 280.00, 3, '["Free WiFi", "Air Conditioning", "Smart TV", "Mini Bar", "Balcony", "Premium Bedding", "Marble Bathroom", "Bathrobe & Slippers", "Nespresso Machine", "Safe"]'],
                ['Deluxe Room', 'Luxurious rooms with stunning views and premium amenities', 380.00, 3, '["Free WiFi", "Air Conditioning", "Smart TV", "Mini Bar", "Private Balcony", "Sea/City View", "Premium Bedding", "Marble Bathroom", "Rain Shower", "Butler Service"]'],
                ['Junior Suite', 'Spacious suites with separate seating area and luxury amenities', 480.00, 4, '["Free WiFi", "Air Conditioning", "Smart TV", "Mini Bar", "Separate Living Area", "Premium Views", "King Bed", "Marble Bathroom", "Jacuzzi", "Butler Service", "Welcome Amenities"]'],
                ['Executive Suite', 'Sophisticated suites with separate living and dining areas', 680.00, 4, '["Free WiFi", "Air Conditioning", "Smart TV", "Full Mini Bar", "Separate Living Room", "Dining Area", "Premium Views", "King Bed", "Marble Bathroom", "Jacuzzi", "Butler Service", "Executive Lounge Access"]'],
                ['Presidential Suite', 'Ultimate luxury with panoramic views and exclusive amenities', 1200.00, 6, '["Free WiFi", "Air Conditioning", "Smart TV", "Full Bar", "Separate Living Room", "Dining Room", "Kitchen", "Panoramic Views", "King Bed", "Master Bathroom", "Jacuzzi", "Private Terrace", "Personal Butler", "Limousine Service"]'],
                ['Penthouse Suite', 'Exclusive top-floor luxury with private terrace and premium services', 1800.00, 8, '["Free WiFi", "Air Conditioning", "Multiple Smart TVs", "Full Bar", "Multiple Bedrooms", "Full Kitchen", "Panoramic Views", "Private Terrace", "Pool Access", "Master Bathrooms", "Multiple Jacuzzis", "Personal Butler", "Private Chef Available"]']
            ];

            $stmt = $pdo->prepare("INSERT INTO room_categories (category_name, description, base_price, max_occupancy, amenities) VALUES (?, ?, ?, ?, ?)");
            foreach ($categories as $category) {
                $stmt->execute($category);
            }
        }

        // Get category IDs
        $category_ids = [];
        $categories_result = fetchAll("SELECT category_id, category_name FROM room_categories ORDER BY base_price");
        foreach ($categories_result as $cat) {
            $category_ids[$cat['category_name']] = $cat['category_id'];
        }



        // Create a comprehensive room insertion with all required fields
        $basic_room_stmt = $pdo->prepare("
            INSERT INTO rooms (room_number, category_id, floor_number, room_size, bed_type, max_occupancy, base_price, has_balcony, has_sea_view, maintenance_status, created_at, updated_at)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'available', NOW(), NOW())
        ");

        // Insert comprehensive room data with all required fields
        // Format: [room_number, category_name, floor, size, bed_type, max_occupancy, base_price, has_balcony, has_sea_view]
        $basic_rooms = [
            ['101', 'Classic Room', 1, 28.5, 'Queen', 2, 180.00, 0, 0],
            ['102', 'Classic Room', 1, 28.5, 'Twin', 2, 180.00, 0, 0],
            ['103', 'Classic Room', 1, 28.5, 'Queen', 2, 180.00, 0, 0],
            ['104', 'Classic Room', 1, 30.0, 'King', 2, 180.00, 0, 0],
            ['105', 'Classic Room', 1, 28.5, 'Queen', 2, 180.00, 0, 0],
            ['201', 'Classic Room', 2, 28.5, 'Queen', 2, 180.00, 1, 0],
            ['202', 'Classic Room', 2, 28.5, 'Twin', 2, 180.00, 1, 0],
            ['203', 'Classic Room', 2, 30.0, 'King', 2, 180.00, 1, 0],
            ['204', 'Classic Room', 2, 28.5, 'Queen', 2, 180.00, 1, 0],
            ['205', 'Classic Room', 2, 28.5, 'Queen', 2, 180.00, 1, 0],

            ['301', 'Superior Room', 3, 35.0, 'King Bed'],
            ['302', 'Superior Room', 3, 35.0, 'Queen Bed'],
            ['303', 'Superior Room', 3, 37.0, 'King Bed'],
            ['304', 'Superior Room', 3, 35.0, 'Twin Beds'],
            ['305', 'Superior Room', 3, 35.0, 'King Bed'],
            ['401', 'Superior Room', 4, 35.0, 'King Bed'],
            ['402', 'Superior Room', 4, 35.0, 'Queen Bed'],
            ['403', 'Superior Room', 4, 37.0, 'King Bed'],
            ['404', 'Superior Room', 4, 35.0, 'King Bed'],
            ['405', 'Superior Room', 4, 35.0, 'Queen Bed'],

            ['501', 'Deluxe Room', 5, 42.0, 'King Bed'],
            ['502', 'Deluxe Room', 5, 42.0, 'King Bed'],
            ['503', 'Deluxe Room', 5, 45.0, 'King Bed'],
            ['504', 'Deluxe Room', 5, 42.0, 'Queen Bed'],
            ['505', 'Deluxe Room', 5, 42.0, 'King Bed'],
            ['601', 'Deluxe Room', 6, 42.0, 'King Bed'],
            ['602', 'Deluxe Room', 6, 42.0, 'King Bed'],
            ['603', 'Deluxe Room', 6, 45.0, 'King Bed'],
            ['604', 'Deluxe Room', 6, 42.0, 'Queen Bed'],
            ['605', 'Deluxe Room', 6, 42.0, 'King Bed'],

            ['701', 'Junior Suite', 7, 55.0, 'King Bed'],
            ['702', 'Junior Suite', 7, 55.0, 'King Bed'],
            ['703', 'Junior Suite', 7, 58.0, 'King Bed'],
            ['704', 'Junior Suite', 7, 55.0, 'King Bed'],
            ['801', 'Junior Suite', 8, 55.0, 'King Bed'],
            ['802', 'Junior Suite', 8, 55.0, 'King Bed'],
            ['803', 'Junior Suite', 8, 58.0, 'King Bed'],

            ['901', 'Executive Suite', 9, 75.0, 'King Bed'],
            ['902', 'Executive Suite', 9, 75.0, 'King Bed'],
            ['1001', 'Executive Suite', 10, 75.0, 'King Bed'],

            ['1101', 'Presidential Suite', 11, 120.0, 'King Bed'],
            ['1201', 'Penthouse Suite', 12, 200.0, 'King Bed'],
        ];

        foreach ($basic_rooms as $room) {
            $category_name = $room[1];
            $room[1] = $category_ids[$category_name] ?? 1; // Replace category name with ID
            $basic_room_stmt->execute($room);
        }

        // Now add professional images for each room
        $image_stmt = $pdo->prepare("
            INSERT INTO room_images (room_id, image_url, image_caption, image_type, is_primary, sort_order)
            VALUES (?, ?, ?, ?, ?, ?)
        ");

        // Get all inserted rooms to add images
        $inserted_rooms = fetchAll("
            SELECT r.room_id, r.room_number, rc.category_name
            FROM rooms r
            JOIN room_categories rc ON r.category_id = rc.category_id
            ORDER BY r.room_number
        ");

        foreach ($inserted_rooms as $index => $room) {
            $room_number = $room['room_number'];
            $category = strtolower(str_replace(' ', '-', $room['category_name']));
            $room_id = $room['room_id'];

            // Create image URLs based on room category and number
            $images = [
                [
                    'url' => "https://images.unsplash.com/photo-1611892440504-42a792e24d32?w=800&h=600&fit=crop&crop=center",
                    'caption' => "Main view of Room {$room_number}",
                    'type' => 'main',
                    'is_primary' => 1,
                    'sort_order' => 1
                ],
                [
                    'url' => "https://images.unsplash.com/photo-1586023492125-27b2c045efd7?w=800&h=600&fit=crop&crop=center",
                    'caption' => "Bedroom area of Room {$room_number}",
                    'type' => 'bedroom',
                    'is_primary' => 0,
                    'sort_order' => 2
                ],
                [
                    'url' => "https://images.unsplash.com/photo-1584132967334-10e028bd69f7?w=800&h=600&fit=crop&crop=center",
                    'caption' => "Luxury bathroom in Room {$room_number}",
                    'type' => 'bathroom',
                    'is_primary' => 0,
                    'sort_order' => 3
                ],
                [
                    'url' => "https://images.unsplash.com/photo-1571896349842-33c89424de2d?w=800&h=600&fit=crop&crop=center",
                    'caption' => "Balcony view from Room {$room_number}",
                    'type' => 'balcony',
                    'is_primary' => 0,
                    'sort_order' => 4
                ],
                [
                    'url' => "https://images.unsplash.com/photo-1566073771259-6a8506099945?w=800&h=600&fit=crop&crop=center",
                    'caption' => "Stunning view from Room {$room_number}",
                    'type' => 'view',
                    'is_primary' => 0,
                    'sort_order' => 5
                ]
            ];

            // Add category-specific professional images
            if (strpos($category, 'classic') !== false) {
                $images = [
                    ['url' => "https://images.unsplash.com/photo-1611892440504-42a792e24d32?w=800&h=600&fit=crop&crop=center", 'caption' => "Classic Room {$room_number} - Main View", 'type' => 'main', 'is_primary' => 1, 'sort_order' => 1],
                    ['url' => "https://images.unsplash.com/photo-1586023492125-27b2c045efd7?w=800&h=600&fit=crop&crop=center", 'caption' => "Comfortable bedroom area", 'type' => 'bedroom', 'is_primary' => 0, 'sort_order' => 2],
                    ['url' => "https://images.unsplash.com/photo-1584132967334-10e028bd69f7?w=800&h=600&fit=crop&crop=center", 'caption' => "Modern bathroom facilities", 'type' => 'bathroom', 'is_primary' => 0, 'sort_order' => 3],
                    ['url' => "https://images.unsplash.com/photo-1571896349842-33c89424de2d?w=800&h=600&fit=crop&crop=center", 'caption' => "City view from window", 'type' => 'view', 'is_primary' => 0, 'sort_order' => 4],
                    ['url' => "https://images.unsplash.com/photo-1566073771259-6a8506099945?w=800&h=600&fit=crop&crop=center", 'caption' => "Room amenities and workspace", 'type' => 'amenity', 'is_primary' => 0, 'sort_order' => 5]
                ];
            } elseif (strpos($category, 'superior') !== false) {
                $images = [
                    ['url' => "https://images.unsplash.com/photo-1582719478250-c89cae4dc85b?w=800&h=600&fit=crop&crop=center", 'caption' => "Superior Room {$room_number} - Elegant Design", 'type' => 'main', 'is_primary' => 1, 'sort_order' => 1],
                    ['url' => "https://images.unsplash.com/photo-1590490360182-c33d57733427?w=800&h=600&fit=crop&crop=center", 'caption' => "Spacious bedroom with premium bedding", 'type' => 'bedroom', 'is_primary' => 0, 'sort_order' => 2],
                    ['url' => "https://images.unsplash.com/photo-1584132967334-10e028bd69f7?w=800&h=600&fit=crop&crop=center", 'caption' => "Marble bathroom with premium fixtures", 'type' => 'bathroom', 'is_primary' => 0, 'sort_order' => 3],
                    ['url' => "https://images.unsplash.com/photo-1571896349842-33c89424de2d?w=800&h=600&fit=crop&crop=center", 'caption' => "Private balcony with sea views", 'type' => 'balcony', 'is_primary' => 0, 'sort_order' => 4],
                    ['url' => "https://images.unsplash.com/photo-1566073771259-6a8506099945?w=800&h=600&fit=crop&crop=center", 'caption' => "Stunning ocean views", 'type' => 'view', 'is_primary' => 0, 'sort_order' => 5]
                ];
            } elseif (strpos($category, 'deluxe') !== false) {
                $images = [
                    ['url' => "https://images.unsplash.com/photo-1590490360182-c33d57733427?w=800&h=600&fit=crop&crop=center", 'caption' => "Deluxe Room {$room_number} - Luxury Interior", 'type' => 'main', 'is_primary' => 1, 'sort_order' => 1],
                    ['url' => "https://images.unsplash.com/photo-1578683010236-d716f9a3f461?w=800&h=600&fit=crop&crop=center", 'caption' => "King bed with premium linens", 'type' => 'bedroom', 'is_primary' => 0, 'sort_order' => 2],
                    ['url' => "https://images.unsplash.com/photo-1584132967334-10e028bd69f7?w=800&h=600&fit=crop&crop=center", 'caption' => "Spa-like bathroom with jacuzzi", 'type' => 'bathroom', 'is_primary' => 0, 'sort_order' => 3],
                    ['url' => "https://images.unsplash.com/photo-1571896349842-33c89424de2d?w=800&h=600&fit=crop&crop=center", 'caption' => "Spacious balcony with panoramic views", 'type' => 'balcony', 'is_primary' => 0, 'sort_order' => 4],
                    ['url' => "https://images.unsplash.com/photo-1566073771259-6a8506099945?w=800&h=600&fit=crop&crop=center", 'caption' => "Breathtaking sea and city views", 'type' => 'view', 'is_primary' => 0, 'sort_order' => 5]
                ];
            } elseif (strpos($category, 'junior') !== false) {
                $images = [
                    ['url' => "https://images.unsplash.com/photo-1578683010236-d716f9a3f461?w=800&h=600&fit=crop&crop=center", 'caption' => "Junior Suite {$room_number} - Spacious Living", 'type' => 'main', 'is_primary' => 1, 'sort_order' => 1],
                    ['url' => "https://images.unsplash.com/photo-1591088398332-8a7791972843?w=800&h=600&fit=crop&crop=center", 'caption' => "Separate seating area", 'type' => 'bedroom', 'is_primary' => 0, 'sort_order' => 2],
                    ['url' => "https://images.unsplash.com/photo-1584132967334-10e028bd69f7?w=800&h=600&fit=crop&crop=center", 'caption' => "Luxury bathroom with jacuzzi", 'type' => 'bathroom', 'is_primary' => 0, 'sort_order' => 3],
                    ['url' => "https://images.unsplash.com/photo-1571896349842-33c89424de2d?w=800&h=600&fit=crop&crop=center", 'caption' => "Private balcony with premium views", 'type' => 'balcony', 'is_primary' => 0, 'sort_order' => 4],
                    ['url' => "https://images.unsplash.com/photo-1566073771259-6a8506099945?w=800&h=600&fit=crop&crop=center", 'caption' => "Panoramic sea views", 'type' => 'view', 'is_primary' => 0, 'sort_order' => 5]
                ];
            } elseif (strpos($category, 'executive') !== false) {
                $images = [
                    ['url' => "https://images.unsplash.com/photo-1591088398332-8a7791972843?w=800&h=600&fit=crop&crop=center", 'caption' => "Executive Suite {$room_number} - Premium Luxury", 'type' => 'main', 'is_primary' => 1, 'sort_order' => 1],
                    ['url' => "https://images.unsplash.com/photo-1618773928121-c32242e63f39?w=800&h=600&fit=crop&crop=center", 'caption' => "Separate living and dining areas", 'type' => 'bedroom', 'is_primary' => 0, 'sort_order' => 2],
                    ['url' => "https://images.unsplash.com/photo-1584132967334-10e028bd69f7?w=800&h=600&fit=crop&crop=center", 'caption' => "Master bathroom with premium amenities", 'type' => 'bathroom', 'is_primary' => 0, 'sort_order' => 3],
                    ['url' => "https://images.unsplash.com/photo-1571896349842-33c89424de2d?w=800&h=600&fit=crop&crop=center", 'caption' => "Executive balcony with city views", 'type' => 'balcony', 'is_primary' => 0, 'sort_order' => 4],
                    ['url' => "https://images.unsplash.com/photo-1566073771259-6a8506099945?w=800&h=600&fit=crop&crop=center", 'caption' => "Spectacular panoramic views", 'type' => 'view', 'is_primary' => 0, 'sort_order' => 5]
                ];
            } elseif (strpos($category, 'presidential') !== false) {
                $images = [
                    ['url' => "https://images.unsplash.com/photo-1618773928121-c32242e63f39?w=800&h=600&fit=crop&crop=center", 'caption' => "Presidential Suite {$room_number} - Ultimate Luxury", 'type' => 'main', 'is_primary' => 1, 'sort_order' => 1],
                    ['url' => "https://images.unsplash.com/photo-1582719478250-c89cae4dc85b?w=800&h=600&fit=crop&crop=center", 'caption' => "Master bedroom with king bed", 'type' => 'bedroom', 'is_primary' => 0, 'sort_order' => 2],
                    ['url' => "https://images.unsplash.com/photo-1584132967334-10e028bd69f7?w=800&h=600&fit=crop&crop=center", 'caption' => "Presidential bathroom with luxury fixtures", 'type' => 'bathroom', 'is_primary' => 0, 'sort_order' => 3],
                    ['url' => "https://images.unsplash.com/photo-1571896349842-33c89424de2d?w=800&h=600&fit=crop&crop=center", 'caption' => "Private terrace with exclusive views", 'type' => 'balcony', 'is_primary' => 0, 'sort_order' => 4],
                    ['url' => "https://images.unsplash.com/photo-1566073771259-6a8506099945?w=800&h=600&fit=crop&crop=center", 'caption' => "Exclusive panoramic city and sea views", 'type' => 'view', 'is_primary' => 0, 'sort_order' => 5]
                ];
            } elseif (strpos($category, 'penthouse') !== false) {
                $images = [
                    ['url' => "https://images.unsplash.com/photo-1582719478250-c89cae4dc85b?w=800&h=600&fit=crop&crop=center", 'caption' => "Penthouse Suite {$room_number} - Exclusive Luxury", 'type' => 'main', 'is_primary' => 1, 'sort_order' => 1],
                    ['url' => "https://images.unsplash.com/photo-1618773928121-c32242e63f39?w=800&h=600&fit=crop&crop=center", 'caption' => "Multiple bedrooms with premium furnishing", 'type' => 'bedroom', 'is_primary' => 0, 'sort_order' => 2],
                    ['url' => "https://images.unsplash.com/photo-1584132967334-10e028bd69f7?w=800&h=600&fit=crop&crop=center", 'caption' => "Master bathroom with multiple jacuzzis", 'type' => 'bathroom', 'is_primary' => 0, 'sort_order' => 3],
                    ['url' => "https://images.unsplash.com/photo-1571896349842-33c89424de2d?w=800&h=600&fit=crop&crop=center", 'caption' => "Private terrace with pool access", 'type' => 'balcony', 'is_primary' => 0, 'sort_order' => 4],
                    ['url' => "https://images.unsplash.com/photo-1566073771259-6a8506099945?w=800&h=600&fit=crop&crop=center", 'caption' => "360-degree panoramic views", 'type' => 'view', 'is_primary' => 0, 'sort_order' => 5]
                ];
            }

            // Insert images for this room
            foreach ($images as $image) {
                $image_stmt->execute([
                    $room_id,
                    $image['url'],
                    $image['caption'],
                    $image['type'],
                    $image['is_primary'],
                    $image['sort_order']
                ]);
            }
        }

        // Create default room image if it doesn't exist
        $default_image_path = '../assets/images/default-room.jpg';
        if (!file_exists($default_image_path)) {
            // Create a simple default image placeholder
            $default_dir = dirname($default_image_path);
            if (!file_exists($default_dir)) {
                mkdir($default_dir, 0755, true);
            }
            // Use a professional hotel room image as default
            file_put_contents($default_image_path, file_get_contents('https://images.unsplash.com/photo-1611892440504-42a792e24d32?w=800&h=600&fit=crop&crop=center'));
        }

        $pdo->commit();
        $total_images = count($inserted_rooms) * 5;
        $success_message = "Successfully populated the database with luxury rooms! Added " . count($basic_rooms) . " rooms across 7 categories with {$total_images} professional images.";

    } catch (Exception $e) {
        if (isset($pdo)) {
            $pdo->rollBack();
        }
        $error_message = "Error populating rooms: " . $e->getMessage();
    }
}

// Get current room count
$room_count = safeQuery("SELECT COUNT(*) as count FROM rooms", 'count', 0);
$category_count = safeQuery("SELECT COUNT(*) as count FROM room_categories", 'count', 0);
$image_count = safeQuery("SELECT COUNT(*) as count FROM room_images", 'count', 0);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Populate Luxury Rooms - Evita Hotel Admin</title>
    
    <!-- Bootstrap CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- Font Awesome -->
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <!-- Google Fonts -->
    <link href="https://fonts.googleapis.com/css2?family=Montserrat:wght@300;400;500;600;700;800&family=Cormorant+Garamond:ital,wght@0,300;0,400;0,500;0,600;0,700;1,300;1,400;1,500&family=Lora:ital,wght@0,300;0,400;0,500;0,600;1,300;1,400;1,500&display=swap" rel="stylesheet">
    
    <!-- Custom CSS -->
    <link href="../assets/css/style.css" rel="stylesheet">
    
    <style>
        .populate-container {
            background: linear-gradient(135deg, var(--luxury-pearl) 0%, var(--luxury-white) 100%);
            min-height: 100vh;
            padding: 2rem 0;
        }
        
        .populate-card {
            background: var(--luxury-white);
            border-radius: 20px;
            box-shadow: var(--shadow-large);
            overflow: hidden;
            max-width: 800px;
            margin: 0 auto;
        }
        
        .populate-header {
            background: linear-gradient(135deg, var(--luxury-black) 0%, var(--luxury-charcoal) 100%);
            color: var(--luxury-white);
            padding: 2rem;
            text-align: center;
        }
        
        .populate-header h1 {
            font-family: var(--font-display);
            font-size: 2.5rem;
            font-weight: 400;
            margin-bottom: 0.5rem;
        }
        
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 1.5rem;
            margin: 2rem 0;
        }
        
        .stat-card {
            background: var(--luxury-cream);
            padding: 1.5rem;
            border-radius: 15px;
            text-align: center;
            border: 2px solid rgba(212, 175, 55, 0.2);
        }
        
        .stat-number {
            font-size: 2.5rem;
            font-weight: 700;
            color: var(--luxury-gold);
            margin-bottom: 0.5rem;
        }
        
        .stat-label {
            font-family: var(--font-primary);
            font-weight: 600;
            color: var(--luxury-black);
        }
        
        .populate-btn {
            background: var(--luxury-gold);
            color: var(--luxury-white);
            border: none;
            padding: 1rem 2rem;
            border-radius: 10px;
            font-family: var(--font-primary);
            font-weight: 600;
            font-size: 1.125rem;
            cursor: pointer;
            transition: all var(--transition-base);
            width: 100%;
        }
        
        .populate-btn:hover {
            background: var(--luxury-gold-dark);
            transform: translateY(-2px);
        }
        
        .populate-btn:disabled {
            background: var(--luxury-gray);
            cursor: not-allowed;
            transform: none;
        }
        
        .feature-list {
            list-style: none;
            padding: 0;
        }
        
        .feature-list li {
            padding: 0.5rem 0;
            border-bottom: 1px solid rgba(212, 175, 55, 0.1);
            display: flex;
            align-items: center;
        }
        
        .feature-list li:last-child {
            border-bottom: none;
        }
        
        .feature-list i {
            color: var(--luxury-gold);
            margin-right: 0.75rem;
            width: 20px;
        }
        
        .warning-box {
            background: rgba(255, 193, 7, 0.1);
            border: 2px solid rgba(255, 193, 7, 0.3);
            border-radius: 10px;
            padding: 1.5rem;
            margin: 1.5rem 0;
        }
        
        .warning-box h5 {
            color: #856404;
            margin-bottom: 1rem;
        }
        
        .warning-box p {
            color: #856404;
            margin: 0;
        }
    </style>
</head>
<body>
    <div class="populate-container">
        <div class="container">
            <div class="populate-card">
                <div class="populate-header">
                    <h1><i class="fas fa-database"></i> Populate Luxury Rooms</h1>
                    <p>Add a comprehensive collection of luxury rooms to your hotel system</p>
                </div>
                
                <div class="p-4">
                    <?php if ($success_message): ?>
                    <div class="alert alert-success">
                        <i class="fas fa-check-circle"></i> <?php echo $success_message; ?>
                        <div class="mt-3">
                            <a href="rooms.php" class="btn btn-primary me-2">View Rooms</a>
                            <a href="dashboard.php" class="btn btn-secondary">Go to Dashboard</a>
                        </div>
                    </div>
                    <?php endif; ?>

                    <?php if ($error_message): ?>
                    <div class="alert alert-danger">
                        <i class="fas fa-exclamation-circle"></i> <?php echo $error_message; ?>
                    </div>
                    <?php endif; ?>
                    
                    <!-- Current Statistics -->
                    <div class="stats-grid">
                        <div class="stat-card">
                            <div class="stat-number"><?php echo $room_count; ?></div>
                            <div class="stat-label">Total Rooms</div>
                        </div>
                        <div class="stat-card">
                            <div class="stat-number"><?php echo $category_count; ?></div>
                            <div class="stat-label">Room Categories</div>
                        </div>
                        <div class="stat-card">
                            <div class="stat-number"><?php echo $image_count; ?></div>
                            <div class="stat-label">Room Images</div>
                        </div>
                    </div>
                    
                    <!-- Features Overview -->
                    <div class="row">
                        <div class="col-md-6">
                            <h4 class="mb-3"><i class="fas fa-star text-warning"></i> What You'll Get</h4>
                            <ul class="feature-list">
                                <li><i class="fas fa-bed"></i> 40+ Luxury Rooms</li>
                                <li><i class="fas fa-layer-group"></i> 7 Room Categories</li>
                                <li><i class="fas fa-images"></i> 200+ Professional Images</li>
                                <li><i class="fas fa-eye"></i> Multiple View Types</li>
                                <li><i class="fas fa-wifi"></i> Comprehensive Amenities</li>
                                <li><i class="fas fa-wheelchair"></i> Accessibility Options</li>
                                <li><i class="fas fa-paw"></i> Pet-Friendly Rooms</li>
                                <li><i class="fas fa-crown"></i> Presidential & Penthouse Suites</li>
                            </ul>
                        </div>
                        
                        <div class="col-md-6">
                            <h4 class="mb-3"><i class="fas fa-building text-info"></i> Room Categories</h4>
                            <ul class="feature-list">
                                <li><i class="fas fa-circle"></i> Classic Rooms (GH₵ 1,000/night)</li>
                                <li><i class="fas fa-circle"></i> Superior Rooms (GH₵ 1,500/night)</li>
                                <li><i class="fas fa-circle"></i> Deluxe Rooms (GH₵ 2,500/night)</li>
                                <li><i class="fas fa-circle"></i> Junior Suites (GH₵ 3,500/night)</li>
                                <li><i class="fas fa-circle"></i> Executive Suites (GH₵ 5,000/night)</li>
                                <li><i class="fas fa-circle"></i> Presidential Suite (GH₵ 8,000/night)</li>
                                <li><i class="fas fa-circle"></i> Penthouse Suite (GH₵ 12,000/night)</li>
                            </ul>
                        </div>
                    </div>
                    
                    <?php if ($room_count > 0): ?>
                    <div class="warning-box">
                        <h5><i class="fas fa-exclamation-triangle"></i> Important Notice</h5>
                        <p>You already have <?php echo $room_count; ?> rooms in your system. Running this script will add more rooms and may create duplicates if run multiple times. Consider backing up your database first.</p>
                    </div>
                    <?php endif; ?>
                    
                    <!-- Populate Button -->
                    <form method="POST" class="mt-4">
                        <button type="submit" name="populate_rooms" class="populate-btn" 
                                onclick="return confirm('Are you sure you want to populate the database with luxury rooms? This will add new room categories, rooms, and images.')">
                            <i class="fas fa-magic"></i> Populate Luxury Rooms Database
                        </button>
                    </form>
                    
                    <div class="text-center mt-3">
                        <a href="rooms.php" class="btn btn-outline-primary me-2">
                            <i class="fas fa-eye"></i> View Current Rooms
                        </a>
                        <a href="room-wizard.php" class="btn btn-outline-success">
                            <i class="fas fa-plus"></i> Add Custom Room
                        </a>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Scripts -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
