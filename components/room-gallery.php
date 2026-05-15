<?php
/**
 * Professional Room Gallery Component
 * Displays room images with luxury hotel standards
 */

function renderRoomGallery($room_id, $room_data = null) {
    // Get room images
    $images = safeQueryAll("
        SELECT * FROM room_images 
        WHERE room_id = ? 
        ORDER BY is_primary DESC, sort_order ASC, image_id ASC
    ", [$room_id]);
    
    if (empty($images)) {
        // Fallback to default images
        $images = [
            [
                'image_url' => 'assets/images/rooms/default/room-placeholder.jpg',
                'image_caption' => 'Luxury Room',
                'image_type' => 'main',
                'is_primary' => 1
            ]
        ];
    }
    
    $room_number = $room_data['room_number'] ?? 'Room';
    $category_name = $room_data['category_name'] ?? 'Luxury Room';
    
    ob_start();
    ?>
    
    <div class="luxury-room-gallery" data-room-id="<?php echo $room_id; ?>">
        <!-- Main Gallery Container -->
        <div class="gallery-container">
            <!-- Primary Image Display -->
            <div class="primary-image-container">
                <div class="primary-image-wrapper">
                    <img src="<?php echo htmlspecialchars($images[0]['image_url']); ?>" 
                         alt="<?php echo htmlspecialchars($images[0]['image_caption'] ?? $category_name); ?>"
                         class="primary-image"
                         id="primaryImage">
                    
                    <!-- Image Overlay Info -->
                    <div class="image-overlay">
                        <div class="overlay-content">
                            <h3 class="room-title"><?php echo htmlspecialchars($category_name); ?></h3>
                            <p class="room-subtitle"><?php echo htmlspecialchars($room_number); ?></p>
                        </div>
                        
                        <!-- Gallery Controls -->
                        <div class="gallery-controls">
                            <button class="gallery-btn prev-btn" onclick="previousImage()">
                                <i class="fas fa-chevron-left"></i>
                            </button>
                            <button class="gallery-btn next-btn" onclick="nextImage()">
                                <i class="fas fa-chevron-right"></i>
                            </button>
                            <button class="gallery-btn fullscreen-btn" onclick="openFullscreen()">
                                <i class="fas fa-expand"></i>
                            </button>
                        </div>
                        
                        <!-- Image Counter -->
                        <div class="image-counter">
                            <span id="currentImageIndex">1</span> / <span id="totalImages"><?php echo count($images); ?></span>
                        </div>
                    </div>
                </div>
            </div>
            
            <!-- Thumbnail Gallery -->
            <div class="thumbnail-gallery">
                <div class="thumbnail-container">
                    <?php foreach ($images as $index => $image): ?>
                    <div class="thumbnail-item <?php echo $index === 0 ? 'active' : ''; ?>" 
                         onclick="selectImage(<?php echo $index; ?>)"
                         data-image-url="<?php echo htmlspecialchars($image['image_url']); ?>"
                         data-caption="<?php echo htmlspecialchars($image['image_caption'] ?? ''); ?>">
                        <img src="<?php echo htmlspecialchars($image['image_url']); ?>" 
                             alt="<?php echo htmlspecialchars($image['image_caption'] ?? 'Room Image'); ?>"
                             class="thumbnail-image">
                        
                        <!-- Image Type Badge -->
                        <?php if (!empty($image['image_type']) && $image['image_type'] !== 'main'): ?>
                        <div class="image-type-badge">
                            <?php 
                            $type_icons = [
                                'bedroom' => 'fas fa-bed',
                                'bathroom' => 'fas fa-bath',
                                'balcony' => 'fas fa-door-open',
                                'view' => 'fas fa-mountain',
                                'amenity' => 'fas fa-star',
                                'other' => 'fas fa-image'
                            ];
                            $icon = $type_icons[$image['image_type']] ?? 'fas fa-image';
                            ?>
                            <i class="<?php echo $icon; ?>"></i>
                        </div>
                        <?php endif; ?>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
        
        <!-- Image Caption -->
        <div class="image-caption-container">
            <p class="image-caption" id="imageCaption">
                <?php echo htmlspecialchars($images[0]['image_caption'] ?? 'Luxury accommodation with premium amenities'); ?>
            </p>
        </div>
    </div>
    
    <!-- Fullscreen Modal -->
    <div class="fullscreen-modal" id="fullscreenModal">
        <div class="fullscreen-content">
            <button class="close-fullscreen" onclick="closeFullscreen()">
                <i class="fas fa-times"></i>
            </button>
            <img src="" alt="" id="fullscreenImage">
            <div class="fullscreen-controls">
                <button class="fullscreen-nav-btn" onclick="previousImageFullscreen()">
                    <i class="fas fa-chevron-left"></i>
                </button>
                <button class="fullscreen-nav-btn" onclick="nextImageFullscreen()">
                    <i class="fas fa-chevron-right"></i>
                </button>
            </div>
            <div class="fullscreen-caption" id="fullscreenCaption"></div>
        </div>
    </div>
    
    <style>
        .luxury-room-gallery {
            position: relative;
            background: var(--luxury-white);
            border-radius: 20px;
            overflow: hidden;
            box-shadow: var(--shadow-large);
        }
        
        .gallery-container {
            position: relative;
        }
        
        .primary-image-container {
            position: relative;
            height: 400px;
            overflow: hidden;
        }
        
        .primary-image-wrapper {
            position: relative;
            width: 100%;
            height: 100%;
        }
        
        .primary-image {
            width: 100%;
            height: 100%;
            object-fit: cover;
            transition: transform 0.3s ease;
        }
        
        .primary-image:hover {
            transform: scale(1.05);
        }
        
        .image-overlay {
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: linear-gradient(
                to bottom,
                rgba(0,0,0,0.3) 0%,
                transparent 30%,
                transparent 70%,
                rgba(0,0,0,0.5) 100%
            );
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            padding: 1.5rem;
            opacity: 0;
            transition: opacity 0.3s ease;
        }
        
        .primary-image-wrapper:hover .image-overlay {
            opacity: 1;
        }
        
        .overlay-content {
            color: var(--luxury-white);
        }
        
        .room-title {
            font-family: var(--font-display);
            font-size: 1.75rem;
            font-weight: 400;
            margin-bottom: 0.25rem;
        }
        
        .room-subtitle {
            font-family: var(--font-accent);
            font-size: 1rem;
            opacity: 0.9;
            margin: 0;
        }
        
        .gallery-controls {
            position: absolute;
            top: 50%;
            left: 0;
            right: 0;
            transform: translateY(-50%);
            display: flex;
            justify-content: space-between;
            padding: 0 1rem;
        }
        
        .gallery-btn {
            width: 45px;
            height: 45px;
            border: none;
            border-radius: 50%;
            background: rgba(255, 255, 255, 0.9);
            color: var(--luxury-black);
            display: flex;
            align-items: center;
            justify-content: center;
            cursor: pointer;
            transition: all 0.3s ease;
            backdrop-filter: blur(10px);
        }
        
        .gallery-btn:hover {
            background: var(--luxury-white);
            transform: scale(1.1);
        }
        
        .fullscreen-btn {
            position: absolute;
            top: 1rem;
            right: 1rem;
        }
        
        .image-counter {
            position: absolute;
            bottom: 1rem;
            right: 1rem;
            background: rgba(0, 0, 0, 0.7);
            color: var(--luxury-white);
            padding: 0.5rem 1rem;
            border-radius: 20px;
            font-size: 0.875rem;
            font-weight: 500;
        }
        
        .thumbnail-gallery {
            background: var(--luxury-cream);
            padding: 1rem;
        }
        
        .thumbnail-container {
            display: flex;
            gap: 0.75rem;
            overflow-x: auto;
            padding-bottom: 0.5rem;
        }
        
        .thumbnail-item {
            position: relative;
            flex-shrink: 0;
            width: 80px;
            height: 60px;
            border-radius: 8px;
            overflow: hidden;
            cursor: pointer;
            border: 2px solid transparent;
            transition: all 0.3s ease;
        }
        
        .thumbnail-item.active {
            border-color: var(--luxury-gold);
            transform: scale(1.05);
        }
        
        .thumbnail-item:hover {
            transform: scale(1.1);
        }
        
        .thumbnail-image {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }
        
        .image-type-badge {
            position: absolute;
            top: 2px;
            right: 2px;
            background: var(--luxury-gold);
            color: var(--luxury-white);
            width: 16px;
            height: 16px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 0.625rem;
        }
        
        .image-caption-container {
            padding: 1rem 1.5rem;
            background: var(--luxury-white);
        }
        
        .image-caption {
            font-family: var(--font-accent);
            font-style: italic;
            color: var(--luxury-gray);
            margin: 0;
            text-align: center;
        }
        
        /* Fullscreen Modal */
        .fullscreen-modal {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0, 0, 0, 0.95);
            z-index: 9999;
            backdrop-filter: blur(10px);
        }
        
        .fullscreen-content {
            position: relative;
            width: 100%;
            height: 100%;
            display: flex;
            align-items: center;
            justify-content: center;
        }
        
        .close-fullscreen {
            position: absolute;
            top: 2rem;
            right: 2rem;
            background: none;
            border: none;
            color: var(--luxury-white);
            font-size: 2rem;
            cursor: pointer;
            z-index: 10001;
        }
        
        #fullscreenImage {
            max-width: 90%;
            max-height: 90%;
            object-fit: contain;
        }
        
        .fullscreen-controls {
            position: absolute;
            top: 50%;
            left: 0;
            right: 0;
            transform: translateY(-50%);
            display: flex;
            justify-content: space-between;
            padding: 0 2rem;
        }
        
        .fullscreen-nav-btn {
            width: 60px;
            height: 60px;
            border: none;
            border-radius: 50%;
            background: rgba(255, 255, 255, 0.2);
            color: var(--luxury-white);
            font-size: 1.5rem;
            cursor: pointer;
            transition: all 0.3s ease;
        }
        
        .fullscreen-nav-btn:hover {
            background: rgba(255, 255, 255, 0.3);
        }
        
        .fullscreen-caption {
            position: absolute;
            bottom: 2rem;
            left: 50%;
            transform: translateX(-50%);
            color: var(--luxury-white);
            text-align: center;
            font-size: 1.125rem;
        }
        
        /* Responsive Design */
        @media (max-width: 768px) {
            .primary-image-container {
                height: 300px;
            }
            
            .thumbnail-item {
                width: 60px;
                height: 45px;
            }
            
            .gallery-btn {
                width: 35px;
                height: 35px;
                font-size: 0.875rem;
            }
        }
    </style>
    
    <script>
        let currentImageIndex = 0;
        let galleryImages = <?php echo json_encode($images); ?>;
        
        function selectImage(index) {
            currentImageIndex = index;
            updatePrimaryImage();
            updateThumbnailSelection();
        }
        
        function nextImage() {
            currentImageIndex = (currentImageIndex + 1) % galleryImages.length;
            updatePrimaryImage();
            updateThumbnailSelection();
        }
        
        function previousImage() {
            currentImageIndex = currentImageIndex === 0 ? galleryImages.length - 1 : currentImageIndex - 1;
            updatePrimaryImage();
            updateThumbnailSelection();
        }
        
        function updatePrimaryImage() {
            const primaryImage = document.getElementById('primaryImage');
            const imageCaption = document.getElementById('imageCaption');
            const currentImageCounter = document.getElementById('currentImageIndex');
            
            if (galleryImages[currentImageIndex]) {
                primaryImage.src = galleryImages[currentImageIndex].image_url;
                primaryImage.alt = galleryImages[currentImageIndex].image_caption || 'Room Image';
                imageCaption.textContent = galleryImages[currentImageIndex].image_caption || 'Luxury accommodation with premium amenities';
                currentImageCounter.textContent = currentImageIndex + 1;
            }
        }
        
        function updateThumbnailSelection() {
            document.querySelectorAll('.thumbnail-item').forEach((item, index) => {
                item.classList.toggle('active', index === currentImageIndex);
            });
        }
        
        function openFullscreen() {
            const modal = document.getElementById('fullscreenModal');
            const fullscreenImage = document.getElementById('fullscreenImage');
            const fullscreenCaption = document.getElementById('fullscreenCaption');
            
            fullscreenImage.src = galleryImages[currentImageIndex].image_url;
            fullscreenImage.alt = galleryImages[currentImageIndex].image_caption || 'Room Image';
            fullscreenCaption.textContent = galleryImages[currentImageIndex].image_caption || '';
            
            modal.style.display = 'block';
            document.body.style.overflow = 'hidden';
        }
        
        function closeFullscreen() {
            const modal = document.getElementById('fullscreenModal');
            modal.style.display = 'none';
            document.body.style.overflow = 'auto';
        }
        
        function nextImageFullscreen() {
            nextImage();
            const fullscreenImage = document.getElementById('fullscreenImage');
            const fullscreenCaption = document.getElementById('fullscreenCaption');
            
            fullscreenImage.src = galleryImages[currentImageIndex].image_url;
            fullscreenCaption.textContent = galleryImages[currentImageIndex].image_caption || '';
        }
        
        function previousImageFullscreen() {
            previousImage();
            const fullscreenImage = document.getElementById('fullscreenImage');
            const fullscreenCaption = document.getElementById('fullscreenCaption');
            
            fullscreenImage.src = galleryImages[currentImageIndex].image_url;
            fullscreenCaption.textContent = galleryImages[currentImageIndex].image_caption || '';
        }
        
        // Keyboard navigation
        document.addEventListener('keydown', function(e) {
            const modal = document.getElementById('fullscreenModal');
            if (modal.style.display === 'block') {
                switch(e.key) {
                    case 'ArrowLeft':
                        previousImageFullscreen();
                        break;
                    case 'ArrowRight':
                        nextImageFullscreen();
                        break;
                    case 'Escape':
                        closeFullscreen();
                        break;
                }
            }
        });
    </script>
    
    <?php
    return ob_get_clean();
}
?>
