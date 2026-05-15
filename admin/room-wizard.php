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

// Get room categories for dropdown
$categories = safeQueryAll("SELECT * FROM room_categories ORDER BY category_name", []);

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $pdo = (new Database())->getConnection();
        $pdo->beginTransaction();
        
        // Insert room data
        $stmt = $pdo->prepare("
            INSERT INTO rooms (
                room_number, category_id, floor_number, room_size, bed_type, 
                has_balcony, has_sea_view
            ) VALUES (?, ?, ?, ?, ?, ?, ?)
        ");
        
        $stmt->execute([
            $_POST['room_number'],
            $_POST['category_id'],
            $_POST['floor_number'],
            $_POST['room_size'],
            $_POST['bed_type'],
            isset($_POST['has_balcony']) ? 1 : 0,
            isset($_POST['has_sea_view']) ? 1 : 0
        ]);
        
        $room_id = $pdo->lastInsertId();
        
        // Handle image uploads
        if (isset($_FILES['room_images']) && !empty($_FILES['room_images']['name'][0])) {
            $upload_dir = '../assets/images/rooms/custom/';
            if (!file_exists($upload_dir)) {
                mkdir($upload_dir, 0777, true);
            }
            
            foreach ($_FILES['room_images']['tmp_name'] as $key => $tmp_name) {
                if (!empty($tmp_name)) {
                    $file_name = $_FILES['room_images']['name'][$key];
                    $file_ext = strtolower(pathinfo($file_name, PATHINFO_EXTENSION));
                    $allowed_types = ['jpg', 'jpeg', 'png', 'webp'];
                    
                    if (in_array($file_ext, $allowed_types)) {
                        $new_filename = 'room_' . $room_id . '_' . ($key + 1) . '.' . $file_ext;
                        $upload_path = $upload_dir . $new_filename;
                        
                        if (move_uploaded_file($tmp_name, $upload_path)) {
                            $image_url = 'assets/images/rooms/custom/' . $new_filename;
                            $caption = $_POST['image_captions'][$key] ?? '';
                            $is_primary = ($key === 0) ? 1 : 0;
                            
                            $img_stmt = $pdo->prepare("
                                INSERT INTO room_images (room_id, image_url, image_caption, is_primary)
                                VALUES (?, ?, ?, ?)
                            ");
                            $img_stmt->execute([$room_id, $image_url, $caption, $is_primary]);
                        }
                    }
                }
            }
        }
        
        $pdo->commit();
        $success_message = "Room created successfully!";
        
    } catch (Exception $e) {
        $pdo->rollBack();
        $error_message = "Error creating room: " . $e->getMessage();
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Room Creation Wizard - Evita Hotel Admin</title>
    
    <!-- Preload critical resources -->
    <link rel="preload" href="https://fonts.googleapis.com/css2?family=Montserrat:wght@300;400;500;600;700;800&family=Cormorant+Garamond:ital,wght@0,300;0,400;0,500;0,600;0,700;1,300;1,400;1,500&family=Lora:ital,wght@0,300;0,400;0,500;0,600;1,300;1,400;1,500&display=swap" as="style">

    <!-- Bootstrap CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- Font Awesome -->
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <!-- Google Fonts -->
    <link href="https://fonts.googleapis.com/css2?family=Montserrat:wght@300;400;500;600;700;800&family=Cormorant+Garamond:ital,wght@0,300;0,400;0,500;0,600;0,700;1,300;1,400;1,500&family=Lora:ital,wght@0,300;0,400;0,500;0,600;1,300;1,400;1,500&display=swap" rel="stylesheet">
    
    <!-- Custom CSS -->
    <link href="../assets/css/style.css" rel="stylesheet">
    
    <style>
        .wizard-container {
            background: linear-gradient(135deg, var(--luxury-pearl) 0%, var(--luxury-white) 100%);
            min-height: 100vh;
            padding: 2rem 0;
        }
        
        .wizard-card {
            background: var(--luxury-white);
            border-radius: 20px;
            box-shadow: var(--shadow-large);
            overflow: hidden;
            max-width: 1000px;
            margin: 0 auto;
        }
        
        .wizard-header {
            background: linear-gradient(135deg, var(--luxury-black) 0%, var(--luxury-charcoal) 100%);
            color: var(--luxury-white);
            padding: 2rem;
            text-align: center;
        }
        
        .wizard-header h1 {
            font-family: var(--font-display);
            font-size: 2.5rem;
            font-weight: 400;
            margin-bottom: 0.5rem;
        }
        
        .wizard-steps {
            display: flex;
            justify-content: center;
            padding: 1.5rem 2rem;
            background: var(--luxury-cream);
            border-bottom: 1px solid rgba(212, 175, 55, 0.2);
        }
        
        .step {
            display: flex;
            align-items: center;
            margin: 0 1rem;
            color: var(--luxury-gray);
            font-weight: 500;
        }
        
        .step.active {
            color: var(--luxury-gold);
        }
        
        .step-number {
            width: 30px;
            height: 30px;
            border-radius: 50%;
            background: var(--luxury-gray);
            color: var(--luxury-white);
            display: flex;
            align-items: center;
            justify-content: center;
            margin-right: 0.5rem;
            font-size: 0.875rem;
            font-weight: 600;
        }
        
        .step.active .step-number {
            background: var(--luxury-gold);
        }
        
        .wizard-content {
            padding: 2rem;
        }
        
        .form-section {
            display: none;
            animation: fadeInUp 0.5s ease-out;
        }
        
        .form-section.active {
            display: block;
        }
        
        .premium-form-group {
            margin-bottom: 1.5rem;
        }
        
        .premium-label {
            font-family: var(--font-primary);
            font-weight: 600;
            color: var(--luxury-black);
            margin-bottom: 0.5rem;
            display: block;
        }
        
        .premium-input {
            width: 100%;
            padding: 0.75rem 1rem;
            border: 2px solid rgba(212, 175, 55, 0.2);
            border-radius: 10px;
            font-family: var(--font-primary);
            font-size: 1rem;
            transition: all var(--transition-base);
        }
        
        .premium-input:focus {
            outline: none;
            border-color: var(--luxury-gold);
            box-shadow: 0 0 0 3px rgba(212, 175, 55, 0.1);
        }
        
        .checkbox-group {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 1rem;
            margin-top: 1rem;
        }
        
        .checkbox-item {
            display: flex;
            align-items: center;
            padding: 0.75rem;
            background: var(--luxury-cream);
            border-radius: 10px;
            transition: all var(--transition-base);
        }
        
        .checkbox-item:hover {
            background: rgba(212, 175, 55, 0.1);
        }
        
        .checkbox-item input[type="checkbox"] {
            margin-right: 0.5rem;
            transform: scale(1.2);
        }
        
        .image-upload-area {
            border: 2px dashed rgba(212, 175, 55, 0.3);
            border-radius: 15px;
            padding: 2rem;
            text-align: center;
            background: var(--luxury-cream);
            transition: all var(--transition-base);
        }
        
        .image-upload-area:hover {
            border-color: var(--luxury-gold);
            background: rgba(212, 175, 55, 0.05);
        }
        
        .wizard-navigation {
            display: flex;
            justify-content: space-between;
            padding: 2rem;
            background: var(--luxury-cream);
            border-top: 1px solid rgba(212, 175, 55, 0.2);
        }
        
        .wizard-btn {
            padding: 0.75rem 2rem;
            border: none;
            border-radius: 10px;
            font-family: var(--font-primary);
            font-weight: 600;
            font-size: 1rem;
            cursor: pointer;
            transition: all var(--transition-base);
        }
        
        .wizard-btn.primary {
            background: var(--luxury-gold);
            color: var(--luxury-white);
        }
        
        .wizard-btn.primary:hover {
            background: var(--luxury-gold-dark);
            transform: translateY(-2px);
        }
        
        .wizard-btn.secondary {
            background: var(--luxury-gray);
            color: var(--luxury-white);
        }
        
        .wizard-btn.secondary:hover {
            background: var(--luxury-charcoal);
        }
        
        @keyframes fadeInUp {
            from {
                opacity: 0;
                transform: translateY(20px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }
        .gold-glow {
            color: var(--luxury-gold);
            text-shadow: 0 0 6px rgba(212,175,55,0.8), 0 0 12px rgba(212,175,55,0.6);
            animation: goldGlow 2s ease-in-out infinite alternate;
        }
        @keyframes goldGlow {
            from { text-shadow: 0 0 4px rgba(212,175,55,0.6); }
            to   { text-shadow: 0 0 12px rgba(212,175,55,1); }
        }
    </style>
</head>
<body>
    <div class="wizard-container">
        <div class="container">
            <div class="wizard-card">
                <div class="wizard-header">
                    <h1 class="gold-glow">Room Creation Wizard</h1>
                    <p class="gold-glow">Create a new luxury accommodation with professional ease</p>
                </div>
                
                <div class="wizard-steps">
                    <div class="step active" data-step="1">
                        <div class="step-number">1</div>
                        <span>Basic Info</span>
                    </div>
                    <div class="step" data-step="2">
                        <div class="step-number">2</div>
                        <span>Features</span>
                    </div>
                    <div class="step" data-step="3">
                        <div class="step-number">3</div>
                        <span>Images</span>
                    </div>
                    <div class="step" data-step="4">
                        <div class="step-number">4</div>
                        <span>Review</span>
                    </div>
                </div>

                <?php if (isset($success_message)): ?>
                <div class="alert alert-success m-3">
                    <i class="fas fa-check-circle"></i> <?php echo $success_message; ?>
                    <a href="rooms.php" class="btn btn-primary ms-3">View Rooms</a>
                </div>
                <?php endif; ?>

                <?php if (isset($error_message)): ?>
                <div class="alert alert-danger m-3">
                    <i class="fas fa-exclamation-circle"></i> <?php echo $error_message; ?>
                </div>
                <?php endif; ?>

                <form method="POST" enctype="multipart/form-data" id="roomWizardForm">
                    <div class="wizard-content">
                        <!-- Step 1: Basic Information -->
                        <div class="form-section active" data-section="1">
                            <h3 class="mb-4"><i class="fas fa-info-circle text-primary"></i> Basic Room Information</h3>
                            
                            <div class="row">
                                <div class="col-md-6">
                                    <div class="premium-form-group">
                                        <label class="premium-label">Room Number *</label>
                                        <input type="text" name="room_number" class="premium-input" required 
                                               placeholder="e.g., 301, A-15, PH-01">
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <div class="premium-form-group">
                                        <label class="premium-label">Room Category *</label>
                                        <select name="category_id" class="premium-input" required>
                                            <option value="">Select Category</option>
                                            <?php foreach ($categories as $category): ?>
                                            <option value="<?php echo $category['category_id']; ?>">
                                                <?php echo htmlspecialchars($category['category_name']); ?> 
                                                ($<?php echo number_format($category['base_price'], 2); ?>/night)
                                            </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                </div>
                            </div>
                            
                            <div class="row">
                                <div class="col-md-4">
                                    <div class="premium-form-group">
                                        <label class="premium-label">Floor Number</label>
                                        <input type="number" name="floor_number" class="premium-input" min="1" max="50">
                                    </div>
                                </div>
                                <div class="col-md-4">
                                    <div class="premium-form-group">
                                        <label class="premium-label">Room Size (m²)</label>
                                        <input type="number" name="room_size" class="premium-input" step="0.1" min="10">
                                    </div>
                                </div>
                                <div class="col-md-4">
                                    <div class="premium-form-group">
                                        <label class="premium-label">Bed Type *</label>
                                        <select name="bed_type" class="premium-input" required>
                                            <option value="">Select Bed Type</option>
                                            <option value="Single Bed">Single Bed</option>
                                            <option value="Twin Beds">Twin Beds</option>
                                            <option value="Queen Bed">Queen Bed</option>
                                            <option value="King Bed">King Bed</option>
                                            <option value="California King">California King</option>
                                            <option value="Sofa Bed">Sofa Bed</option>
                                        </select>
                                    </div>
                                </div>
                            </div>
                            
                            <div class="row">
                                <div class="col-md-6">
                                    <div class="premium-form-group">
                                        <label class="premium-label">Number of Beds</label>
                                        <input type="number" name="bed_count" class="premium-input" min="1" max="5" value="1">
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <div class="premium-form-group">
                                        <label class="premium-label">Number of Bathrooms</label>
                                        <input type="number" name="bathroom_count" class="premium-input" min="1" max="5" value="1">
                                    </div>
                                </div>
                            </div>
                            
                            <div class="premium-form-group">
                                <label class="premium-label">Room Description</label>
                                <textarea name="room_description" class="premium-input" rows="4" 
                                          placeholder="Describe the room's ambiance, style, and key features..."></textarea>
                            </div>
                            
                            <div class="premium-form-group">
                                <label class="premium-label">Special Features</label>
                                <textarea name="special_features" class="premium-input" rows="3"
                                          placeholder="List any unique features, recent renovations, or special amenities..."></textarea>
                            </div>
                        </div>

                        <!-- Step 2: Room Features & Amenities -->
                        <div class="form-section" data-section="2">
                            <h3 class="mb-4"><i class="fas fa-star text-warning"></i> Room Features & Amenities</h3>

                            <div class="row">
                                <div class="col-md-6">
                                    <h5 class="mb-3">Views Available</h5>
                                    <div class="checkbox-group">
                                        <div class="checkbox-item">
                                            <input type="checkbox" name="has_sea_view" id="sea_view">
                                            <label for="sea_view"><i class="fas fa-water text-info"></i> Sea View</label>
                                        </div>
                                        <div class="checkbox-item">
                                            <input type="checkbox" name="has_city_view" id="city_view">
                                            <label for="city_view"><i class="fas fa-city text-secondary"></i> City View</label>
                                        </div>
                                        <div class="checkbox-item">
                                            <input type="checkbox" name="has_garden_view" id="garden_view">
                                            <label for="garden_view"><i class="fas fa-leaf text-success"></i> Garden View</label>
                                        </div>
                                        <div class="checkbox-item">
                                            <input type="checkbox" name="has_mountain_view" id="mountain_view">
                                            <label for="mountain_view"><i class="fas fa-mountain text-primary"></i> Mountain View</label>
                                        </div>
                                        <div class="checkbox-item">
                                            <input type="checkbox" name="has_balcony" id="balcony">
                                            <label for="balcony"><i class="fas fa-door-open text-warning"></i> Private Balcony</label>
                                        </div>
                                    </div>
                                </div>

                                <div class="col-md-6">
                                    <h5 class="mb-3">Standard Amenities</h5>
                                    <div class="checkbox-group">
                                        <div class="checkbox-item">
                                            <input type="checkbox" name="has_wifi" id="wifi" checked>
                                            <label for="wifi"><i class="fas fa-wifi text-primary"></i> Free WiFi</label>
                                        </div>
                                        <div class="checkbox-item">
                                            <input type="checkbox" name="has_ac" id="ac" checked>
                                            <label for="ac"><i class="fas fa-snowflake text-info"></i> Air Conditioning</label>
                                        </div>
                                        <div class="checkbox-item">
                                            <input type="checkbox" name="has_tv" id="tv" checked>
                                            <label for="tv"><i class="fas fa-tv text-dark"></i> Smart TV</label>
                                        </div>
                                        <div class="checkbox-item">
                                            <input type="checkbox" name="has_safe" id="safe">
                                            <label for="safe"><i class="fas fa-lock text-warning"></i> In-Room Safe</label>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <div class="row mt-4">
                                <div class="col-md-6">
                                    <h5 class="mb-3">Premium Amenities</h5>
                                    <div class="checkbox-group">
                                        <div class="checkbox-item">
                                            <input type="checkbox" name="has_minibar" id="minibar">
                                            <label for="minibar"><i class="fas fa-glass-martini text-success"></i> Mini Bar</label>
                                        </div>
                                        <div class="checkbox-item">
                                            <input type="checkbox" name="has_jacuzzi" id="jacuzzi">
                                            <label for="jacuzzi"><i class="fas fa-hot-tub text-danger"></i> Jacuzzi</label>
                                        </div>
                                        <div class="checkbox-item">
                                            <input type="checkbox" name="has_kitchenette" id="kitchenette">
                                            <label for="kitchenette"><i class="fas fa-utensils text-warning"></i> Kitchenette</label>
                                        </div>
                                    </div>
                                </div>

                                <div class="col-md-6">
                                    <h5 class="mb-3">Special Accommodations</h5>
                                    <div class="checkbox-group">
                                        <div class="checkbox-item">
                                            <input type="checkbox" name="smoking_allowed" id="smoking">
                                            <label for="smoking"><i class="fas fa-smoking text-secondary"></i> Smoking Allowed</label>
                                        </div>
                                        <div class="checkbox-item">
                                            <input type="checkbox" name="pet_friendly" id="pet_friendly">
                                            <label for="pet_friendly"><i class="fas fa-paw text-primary"></i> Pet Friendly</label>
                                        </div>
                                        <div class="checkbox-item">
                                            <input type="checkbox" name="wheelchair_accessible" id="wheelchair">
                                            <label for="wheelchair"><i class="fas fa-wheelchair text-info"></i> Wheelchair Accessible</label>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Step 3: Room Images -->
                        <div class="form-section" data-section="3">
                            <h3 class="mb-4"><i class="fas fa-camera text-success"></i> Room Images</h3>
                            <p class="text-muted mb-4">Upload at least 1 high-quality image showcasing the room.</p>

                            <div class="image-upload-area">
                                <i class="fas fa-cloud-upload-alt fa-3x text-primary mb-3"></i>
                                <h5>Upload Room Images</h5>
                                <p class="text-muted">Drag and drop images here or click to browse</p>
                                <input type="file" name="room_images[]" multiple accept="image/*" class="d-none" id="imageUpload">
                                <button type="button" class="wizard-btn primary" onclick="document.getElementById('imageUpload').click()">
                                    <i class="fas fa-plus"></i> Select Images
                                </button>
                            </div>

                            <div id="imagePreview" class="mt-4"></div>

                            <div class="alert alert-info mt-3">
                                <i class="fas fa-info-circle"></i>
                                <strong>Image Guidelines:</strong>
                                <ul class="mb-0 mt-2">
                                    <li>Upload at least 1 image per room</li>
                                    <li>Recommended resolution: 1920x1080 or higher</li>
                                    <li>Supported formats: JPG, PNG, WebP</li>
                                    <li>Maximum file size: 5MB per image</li>
                                    <li>Include: main room view, bedroom, bathroom, balcony/view, amenities</li>
                                </ul>
                            </div>
                        </div>

                        <!-- Step 4: Review & Submit -->
                        <div class="form-section" data-section="4">
                            <h3 class="mb-4"><i class="fas fa-check-circle text-success"></i> Review & Submit</h3>
                            <p class="text-muted mb-4">Please review all information before creating the room.</p>

                            <div class="alert alert-warning">
                                <i class="fas fa-exclamation-triangle"></i>
                                <strong>Final Check:</strong> Ensure all information is accurate as some details may require admin approval to modify later.
                            </div>

                            <div id="reviewContent">
                                <!-- Review content will be populated by JavaScript -->
                            </div>
                        </div>
                    </div>
                    
                    <div class="wizard-navigation">
                        <button type="button" class="wizard-btn secondary" id="prevBtn" style="display: none;">
                            <i class="fas fa-arrow-left"></i> Previous
                        </button>
                        <button type="button" class="wizard-btn primary" id="nextBtn">
                            Next <i class="fas fa-arrow-right"></i>
                        </button>
                        <button type="submit" class="wizard-btn primary" id="submitBtn" style="display: none;">
                            <i class="fas fa-save"></i> Create Room
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Scripts -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        let currentStep = 1;
        const totalSteps = 4;
        
        document.getElementById('nextBtn').addEventListener('click', nextStep);
        document.getElementById('prevBtn').addEventListener('click', prevStep);
        
        function nextStep() {
            if (validateCurrentStep()) {
                if (currentStep < totalSteps) {
                    currentStep++;
                    showStep(currentStep);
                }
            }
        }
        
        function prevStep() {
            if (currentStep > 1) {
                currentStep--;
                showStep(currentStep);
            }
        }
        
        function showStep(step) {
            // Hide all sections
            document.querySelectorAll('.form-section').forEach(section => {
                section.classList.remove('active');
            });
            
            // Show current section
            document.querySelector(`[data-section="${step}"]`).classList.add('active');
            
            // Update step indicators
            document.querySelectorAll('.step').forEach(stepEl => {
                stepEl.classList.remove('active');
            });
            document.querySelector(`[data-step="${step}"]`).classList.add('active');
            
            // Update navigation buttons
            document.getElementById('prevBtn').style.display = step > 1 ? 'block' : 'none';
            document.getElementById('nextBtn').style.display = step < totalSteps ? 'block' : 'none';
            document.getElementById('submitBtn').style.display = step === totalSteps ? 'block' : 'none';
        }
        
        function validateCurrentStep() {
            const currentSection = document.querySelector(`[data-section="${currentStep}"]`);
            const requiredFields = currentSection.querySelectorAll('[required]');

            for (let field of requiredFields) {
                if (!field.value.trim()) {
                    field.focus();
                    alert('Please fill in all required fields.');
                    return false;
                }
            }

            // Special validation for step 3 (images)
            if (currentStep === 3) {
                const imageInput = document.getElementById('imageUpload');
                if (imageInput.files.length < 1) {
                    alert('Please upload at least 1 image for the room.');
                    return false;
                }
            }

            // Update review content for step 4
            if (currentStep === 3) {
                updateReviewContent();
            }

            return true;
        }

        // Image upload handling
        document.getElementById('imageUpload').addEventListener('change', function(e) {
            const files = e.target.files;
            const preview = document.getElementById('imagePreview');
            preview.innerHTML = '';

            if (files.length > 0) {
                const container = document.createElement('div');
                container.className = 'row g-3';

                Array.from(files).forEach((file, index) => {
                    if (file.type.startsWith('image/')) {
                        const col = document.createElement('div');
                        col.className = 'col-md-4';

                        const card = document.createElement('div');
                        card.className = 'card';
                        card.innerHTML = `
                            <img src="${URL.createObjectURL(file)}" class="card-img-top" style="height: 200px; object-fit: cover;">
                            <div class="card-body p-2">
                                <input type="text" name="image_captions[]" class="form-control form-control-sm mb-2"
                                       placeholder="Image caption...">
                                <select name="image_types[]" class="form-control form-control-sm">
                                    <option value="main" ${index === 0 ? 'selected' : ''}>Main View</option>
                                    <option value="bedroom">Bedroom</option>
                                    <option value="bathroom">Bathroom</option>
                                    <option value="balcony">Balcony</option>
                                    <option value="view">View</option>
                                    <option value="amenity">Amenity</option>
                                    <option value="other">Other</option>
                                </select>
                            </div>
                        `;

                        col.appendChild(card);
                        container.appendChild(col);
                    }
                });

                preview.appendChild(container);
            }
        });

        function updateReviewContent() {
            const form = document.getElementById('roomWizardForm');
            const formData = new FormData(form);
            const reviewContent = document.getElementById('reviewContent');

            let html = '<div class="row">';

            // Basic Information
            html += `
                <div class="col-md-6">
                    <div class="card mb-3">
                        <div class="card-header">
                            <h5><i class="fas fa-info-circle"></i> Basic Information</h5>
                        </div>
                        <div class="card-body">
                            <p><strong>Room Number:</strong> ${formData.get('room_number') || 'Not specified'}</p>
                            <p><strong>Category:</strong> ${document.querySelector('[name="category_id"] option:checked')?.text || 'Not selected'}</p>
                            <p><strong>Floor:</strong> ${formData.get('floor_number') || 'Not specified'}</p>
                            <p><strong>Size:</strong> ${formData.get('room_size') || 'Not specified'} m²</p>
                            <p><strong>Bed Type:</strong> ${formData.get('bed_type') || 'Not specified'}</p>
                            <p><strong>Bed Count:</strong> ${formData.get('bed_count') || '1'}</p>
                            <p><strong>Bathrooms:</strong> ${formData.get('bathroom_count') || '1'}</p>
                        </div>
                    </div>
                </div>
            `;

            // Features & Amenities
            const features = [];
            const checkboxes = form.querySelectorAll('input[type="checkbox"]:checked');
            checkboxes.forEach(cb => {
                const label = form.querySelector(`label[for="${cb.id}"]`);
                if (label) {
                    features.push(label.textContent.trim());
                }
            });

            html += `
                <div class="col-md-6">
                    <div class="card mb-3">
                        <div class="card-header">
                            <h5><i class="fas fa-star"></i> Features & Amenities</h5>
                        </div>
                        <div class="card-body">
                            ${features.length > 0 ?
                                '<ul>' + features.map(f => `<li>${f}</li>`).join('') + '</ul>' :
                                '<p class="text-muted">No special features selected</p>'
                            }
                        </div>
                    </div>
                </div>
            `;

            html += '</div>';

            // Images
            const imageFiles = document.getElementById('imageUpload').files;
            if (imageFiles.length > 0) {
                html += `
                    <div class="card">
                        <div class="card-header">
                            <h5><i class="fas fa-camera"></i> Images (${imageFiles.length} uploaded)</h5>
                        </div>
                        <div class="card-body">
                            <div class="row g-2">
                `;

                Array.from(imageFiles).slice(0, 6).forEach(file => {
                    html += `
                        <div class="col-md-2">
                            <img src="${URL.createObjectURL(file)}" class="img-fluid rounded" style="height: 80px; object-fit: cover; width: 100%;">
                        </div>
                    `;
                });

                if (imageFiles.length > 6) {
                    html += `<div class="col-md-2 d-flex align-items-center justify-content-center bg-light rounded" style="height: 80px;">+${imageFiles.length - 6} more</div>`;
                }

                html += `
                            </div>
                        </div>
                    </div>
                `;
            }

            reviewContent.innerHTML = html;
        }
    </script>
</body>
</html>
