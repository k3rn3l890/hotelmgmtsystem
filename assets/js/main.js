/**
 * Evita Hotel - Premium JavaScript Experience
 * World-class interactions and animations
 */

document.addEventListener('DOMContentLoaded', function() {

    // Initialize core functionality
    initializeDateInputs();
    initializeSearchForm();
    initializeSmoothScrolling();
    initializeBootstrapComponents();
    initializeLazyLoading();
    initializeNavigationScrollHandler();

    // Initialize premium features
    initializePremiumAnimations();
    initializeRoomCardInteractions();
    initializeSearchFilters();
    initializeWishlistFunctionality();
    initializeImageGallery();
    initializePremiumScrollEffects();

    // Initialize performance optimizations
    initializeIntersectionObserver();
    initializePreloadOptimizations();
});

/**
 * Initialize date inputs with proper min/max constraints
 */
function initializeDateInputs() {
    const checkinInputs = document.querySelectorAll('input[name="checkin"]');
    const checkoutInputs = document.querySelectorAll('input[name="checkout"]');
    
    const today = new Date().toISOString().split('T')[0];
    const maxDate = new Date();
    maxDate.setFullYear(maxDate.getFullYear() + 1);
    const maxDateStr = maxDate.toISOString().split('T')[0];
    
    checkinInputs.forEach(input => {
        input.min = today;
        input.max = maxDateStr;
        
        input.addEventListener('change', function() {
            const checkinDate = new Date(this.value);
            const minCheckout = new Date(checkinDate);
            minCheckout.setDate(minCheckout.getDate() + 1);
            
            checkoutInputs.forEach(checkoutInput => {
                checkoutInput.min = minCheckout.toISOString().split('T')[0];
                
                // Clear checkout if it's before new checkin
                if (checkoutInput.value && new Date(checkoutInput.value) <= checkinDate) {
                    checkoutInput.value = '';
                }
            });
        });
    });
    
    checkoutInputs.forEach(input => {
        // Set minimum checkout to tomorrow by default
        const tomorrow = new Date();
        tomorrow.setDate(tomorrow.getDate() + 1);
        input.min = tomorrow.toISOString().split('T')[0];
        input.max = maxDateStr;

        // If there's a corresponding check-in input with a value, update accordingly
        const form = input.closest('form');
        if (form) {
            const checkinInput = form.querySelector('input[name="checkin"]');
            if (checkinInput && checkinInput.value) {
                const checkinDate = new Date(checkinInput.value);
                const minCheckout = new Date(checkinDate);
                minCheckout.setDate(minCheckout.getDate() + 1);
                input.min = minCheckout.toISOString().split('T')[0];
            }
        }
    });
}

/**
 * Initialize search form validation
 */
function initializeSearchForm() {
    const searchForms = document.querySelectorAll('form[action*="search.php"]');
    
    searchForms.forEach(form => {
        form.addEventListener('submit', function(e) {
            const checkin = form.querySelector('input[name="checkin"]').value;
            const checkout = form.querySelector('input[name="checkout"]').value;
            
            if (!checkin || !checkout) {
                e.preventDefault();
                showAlert('Please select both check-in and check-out dates.', 'warning');
                return;
            }
            
            const checkinDate = new Date(checkin);
            const checkoutDate = new Date(checkout);
            
            if (checkoutDate <= checkinDate) {
                e.preventDefault();
                showAlert('Check-out date must be after check-in date.', 'warning');
                return;
            }
            
            const today = new Date();
            today.setHours(0, 0, 0, 0);
            
            if (checkinDate < today) {
                e.preventDefault();
                showAlert('Check-in date cannot be in the past.', 'warning');
                return;
            }
        });
    });
}

/**
 * Initialize navigation scroll handler
 */
function initializeNavigationScrollHandler() {
    const navbar = document.querySelector('.luxury-nav');
    if (!navbar) return;

    let lastScrollTop = 0;
    let ticking = false;

    function updateNavbar() {
        const scrollTop = window.pageYOffset || document.documentElement.scrollTop;

        // Add scrolled class when scrolling down
        if (scrollTop > 50) {
            navbar.classList.add('scrolled');
        } else {
            navbar.classList.remove('scrolled');
        }

        // Hide/show navbar on scroll (optional premium feature)
        if (scrollTop > lastScrollTop && scrollTop > 200) {
            // Scrolling down
            navbar.style.transform = 'translateY(-100%)';
        } else {
            // Scrolling up
            navbar.style.transform = 'translateY(0)';
        }

        lastScrollTop = scrollTop;
        ticking = false;
    }

    window.addEventListener('scroll', function() {
        if (!ticking) {
            requestAnimationFrame(updateNavbar);
            ticking = true;
        }
    });
}

/**
 * Initialize smooth scrolling for anchor links
 */
function initializeSmoothScrolling() {
    const anchorLinks = document.querySelectorAll('a[href^="#"]');

    anchorLinks.forEach(link => {
        link.addEventListener('click', function(e) {
            const targetId = this.getAttribute('href');
            const targetElement = document.querySelector(targetId);

            if (targetElement) {
                e.preventDefault();

                const navbar = document.querySelector('.luxury-nav');
                const navbarHeight = navbar ? navbar.offsetHeight : 80;
                const offsetTop = targetElement.offsetTop - navbarHeight;

                window.scrollTo({
                    top: offsetTop,
                    behavior: 'smooth'
                });
            }
        });
    });
}

/**
 * Initialize Bootstrap components
 */
function initializeBootstrapComponents() {
    // Initialize tooltips
    const tooltipTriggerList = [].slice.call(document.querySelectorAll('[data-bs-toggle="tooltip"]'));
    tooltipTriggerList.map(function(tooltipTriggerEl) {
        return new bootstrap.Tooltip(tooltipTriggerEl);
    });
    
    // Initialize popovers
    const popoverTriggerList = [].slice.call(document.querySelectorAll('[data-bs-toggle="popover"]'));
    popoverTriggerList.map(function(popoverTriggerEl) {
        return new bootstrap.Popover(popoverTriggerEl);
    });
}

/**
 * Initialize lazy loading for images
 */
function initializeLazyLoading() {
    const images = document.querySelectorAll('img[data-src]');
    
    if ('IntersectionObserver' in window) {
        const imageObserver = new IntersectionObserver((entries, observer) => {
            entries.forEach(entry => {
                if (entry.isIntersecting) {
                    const img = entry.target;
                    img.src = img.dataset.src;
                    img.classList.remove('lazy');
                    imageObserver.unobserve(img);
                }
            });
        });
        
        images.forEach(img => imageObserver.observe(img));
    } else {
        // Fallback for browsers without IntersectionObserver
        images.forEach(img => {
            img.src = img.dataset.src;
            img.classList.remove('lazy');
        });
    }
}

/**
 * Show alert message
 */
function showAlert(message, type = 'info') {
    const alertContainer = document.getElementById('alert-container') || createAlertContainer();
    
    const alertDiv = document.createElement('div');
    alertDiv.className = `alert alert-${type} alert-dismissible fade show`;
    alertDiv.innerHTML = `
        <i class="fas fa-${getAlertIcon(type)} me-2"></i>
        ${message}
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    `;
    
    alertContainer.appendChild(alertDiv);
    
    // Auto-dismiss after 5 seconds
    setTimeout(() => {
        if (alertDiv.parentNode) {
            alertDiv.remove();
        }
    }, 5000);
}

/**
 * Create alert container if it doesn't exist
 */
function createAlertContainer() {
    const container = document.createElement('div');
    container.id = 'alert-container';
    container.className = 'position-fixed top-0 end-0 p-3';
    container.style.zIndex = '9999';
    document.body.appendChild(container);
    return container;
}

/**
 * Get appropriate icon for alert type
 */
function getAlertIcon(type) {
    const icons = {
        'success': 'check-circle',
        'danger': 'exclamation-circle',
        'warning': 'exclamation-triangle',
        'info': 'info-circle'
    };
    return icons[type] || 'info-circle';
}

/**
 * Format currency
 */
function formatCurrency(amount) {
    return new Intl.NumberFormat('en-GH', {
        style: 'currency',
        currency: 'GHS',
        minimumFractionDigits: 2
    }).format(amount);
}

/**
 * Calculate nights between two dates
 */
function calculateNights(checkin, checkout) {
    const checkinDate = new Date(checkin);
    const checkoutDate = new Date(checkout);
    const timeDiff = checkoutDate.getTime() - checkinDate.getTime();
    return Math.ceil(timeDiff / (1000 * 3600 * 24));
}

/**
 * Validate email format
 */
function validateEmail(email) {
    const emailRegex = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
    return emailRegex.test(email);
}

/**
 * Validate phone number (Ghana format)
 */
function validatePhone(phone) {
    const phoneRegex = /^(\+233|0)[2-9][0-9]{8}$/;
    return phoneRegex.test(phone.replace(/\s/g, ''));
}

/**
 * Show loading spinner
 */
function showLoading(element) {
    const originalContent = element.innerHTML;
    element.innerHTML = '<span class="loading"></span> Loading...';
    element.disabled = true;
    
    return function hideLoading() {
        element.innerHTML = originalContent;
        element.disabled = false;
    };
}

/**
 * Debounce function for search inputs
 */
function debounce(func, wait) {
    let timeout;
    return function executedFunction(...args) {
        const later = () => {
            clearTimeout(timeout);
            func(...args);
        };
        clearTimeout(timeout);
        timeout = setTimeout(later, wait);
    };
}

/**
 * Copy text to clipboard
 */
function copyToClipboard(text) {
    if (navigator.clipboard) {
        navigator.clipboard.writeText(text).then(() => {
            showAlert('Copied to clipboard!', 'success');
        });
    } else {
        // Fallback for older browsers
        const textArea = document.createElement('textarea');
        textArea.value = text;
        document.body.appendChild(textArea);
        textArea.select();
        document.execCommand('copy');
        document.body.removeChild(textArea);
        showAlert('Copied to clipboard!', 'success');
    }
}

/**
 * Initialize room image gallery
 */
function initializeImageGallery() {
    const galleryImages = document.querySelectorAll('.room-gallery img');
    
    galleryImages.forEach(img => {
        img.addEventListener('click', function() {
            const modal = document.createElement('div');
            modal.className = 'modal fade';
            modal.innerHTML = `
                <div class="modal-dialog modal-lg">
                    <div class="modal-content">
                        <div class="modal-header">
                            <h5 class="modal-title">${this.alt}</h5>
                            <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                        </div>
                        <div class="modal-body text-center">
                            <img src="${this.src}" class="img-fluid" alt="${this.alt}">
                        </div>
                    </div>
                </div>
            `;
            
            document.body.appendChild(modal);
            const bsModal = new bootstrap.Modal(modal);
            bsModal.show();
            
            modal.addEventListener('hidden.bs.modal', () => {
                modal.remove();
            });
        });
    });
}

/**
 * Premium Animation System
 */
function initializePremiumAnimations() {
    // Stagger animations for cards
    const cards = document.querySelectorAll('.luxury-card, .luxury-room-card, .accommodation-card');
    cards.forEach((card, index) => {
        card.style.animationDelay = `${index * 100}ms`;
    });

    // Parallax effect for hero sections
    const heroSections = document.querySelectorAll('.luxury-hero, .search-hero');
    heroSections.forEach(hero => {
        window.addEventListener('scroll', () => {
            const scrolled = window.pageYOffset;
            const rate = scrolled * -0.5;
            hero.style.transform = `translateY(${rate}px)`;
        });
    });
}

/**
 * Room Card Premium Interactions
 */
function initializeRoomCardInteractions() {
    const roomCards = document.querySelectorAll('.luxury-room-card, .accommodation-card');

    roomCards.forEach(card => {
        // Add magnetic effect
        card.addEventListener('mousemove', (e) => {
            const rect = card.getBoundingClientRect();
            const x = e.clientX - rect.left;
            const y = e.clientY - rect.top;

            const centerX = rect.width / 2;
            const centerY = rect.height / 2;

            const deltaX = (x - centerX) / centerX;
            const deltaY = (y - centerY) / centerY;

            card.style.transform = `
                perspective(1000px)
                rotateX(${deltaY * 5}deg)
                rotateY(${deltaX * 5}deg)
                translateZ(10px)
            `;
        });

        card.addEventListener('mouseleave', () => {
            card.style.transform = 'perspective(1000px) rotateX(0) rotateY(0) translateZ(0)';
        });

        // Add click ripple effect
        card.addEventListener('click', (e) => {
            const ripple = document.createElement('span');
            const rect = card.getBoundingClientRect();
            const size = Math.max(rect.width, rect.height);
            const x = e.clientX - rect.left - size / 2;
            const y = e.clientY - rect.top - size / 2;

            ripple.style.cssText = `
                position: absolute;
                border-radius: 50%;
                background: rgba(212, 175, 55, 0.3);
                transform: scale(0);
                animation: ripple 0.6s linear;
                width: ${size}px;
                height: ${size}px;
                left: ${x}px;
                top: ${y}px;
                pointer-events: none;
            `;

            card.style.position = 'relative';
            card.appendChild(ripple);

            setTimeout(() => ripple.remove(), 600);
        });
    });
}

/**
 * Advanced Search Filters
 */
function initializeSearchFilters() {
    const sortFilter = document.getElementById('sortFilter');
    if (!sortFilter) return;

    sortFilter.addEventListener('change', function() {
        const roomCards = Array.from(document.querySelectorAll('.luxury-room-card'));
        const container = document.querySelector('.luxury-rooms-grid');

        roomCards.sort((a, b) => {
            const priceA = parseFloat(a.querySelector('.total-price').textContent.replace(/[^\d.]/g, ''));
            const priceB = parseFloat(b.querySelector('.total-price').textContent.replace(/[^\d.]/g, ''));

            switch(this.value) {
                case 'price_low':
                    return priceA - priceB;
                case 'price_high':
                    return priceB - priceA;
                case 'rating':
                    return 0; // All rooms have 5 stars
                case 'size':
                    return 0; // Would need room size data
                default:
                    return 0;
            }
        });

        // Animate the reordering
        roomCards.forEach((card, index) => {
            card.style.order = index;
            card.style.animation = `fadeInUp 0.5s ease-out ${index * 50}ms both`;
        });
    });
}

/**
 * Wishlist Functionality
 */
function initializeWishlistFunctionality() {
    const wishlistBtns = document.querySelectorAll('.wishlist-btn');

    wishlistBtns.forEach(btn => {
        btn.addEventListener('click', function(e) {
            e.preventDefault();
            e.stopPropagation();

            const icon = this.querySelector('i');
            const isActive = icon.classList.contains('fas');

            if (isActive) {
                icon.classList.remove('fas');
                icon.classList.add('far');
                this.style.color = 'var(--luxury-gray)';
                showAlert('Removed from wishlist', 'info');
            } else {
                icon.classList.remove('far');
                icon.classList.add('fas');
                this.style.color = 'var(--luxury-gold)';
                showAlert('Added to wishlist', 'success');

                // Add heart animation
                this.style.animation = 'heartBeat 0.6s ease-in-out';
                setTimeout(() => {
                    this.style.animation = '';
                }, 600);
            }
        });
    });
}

/**
 * Premium Image Gallery
 */
function initializeImageGallery() {
    const galleryBtns = document.querySelectorAll('.view-gallery-btn');

    galleryBtns.forEach(btn => {
        btn.addEventListener('click', function(e) {
            e.preventDefault();
            e.stopPropagation();

            // Create premium modal gallery
            const modal = document.createElement('div');
            modal.className = 'premium-gallery-modal';
            modal.innerHTML = `
                <div class="gallery-modal-overlay">
                    <div class="gallery-modal-content">
                        <div class="gallery-header">
                            <h3>Room Gallery</h3>
                            <button class="gallery-close">
                                <i class="fas fa-times"></i>
                            </button>
                        </div>
                        <div class="gallery-main">
                            <div class="gallery-main-image">
                                <img src="assets/images/default-room.jpg" alt="Room Image">
                            </div>
                            <div class="gallery-thumbnails">
                                <div class="thumbnail active">
                                    <img src="assets/images/default-room.jpg" alt="Room Image 1">
                                </div>
                                <div class="thumbnail">
                                    <img src="assets/images/default-room.jpg" alt="Room Image 2">
                                </div>
                                <div class="thumbnail">
                                    <img src="assets/images/default-room.jpg" alt="Room Image 3">
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            `;

            document.body.appendChild(modal);

            // Animate in
            requestAnimationFrame(() => {
                modal.style.opacity = '1';
                modal.querySelector('.gallery-modal-content').style.transform = 'scale(1)';
            });

            // Close functionality
            modal.querySelector('.gallery-close').addEventListener('click', () => {
                modal.style.opacity = '0';
                modal.querySelector('.gallery-modal-content').style.transform = 'scale(0.9)';
                setTimeout(() => modal.remove(), 300);
            });

            modal.addEventListener('click', (e) => {
                if (e.target === modal) {
                    modal.querySelector('.gallery-close').click();
                }
            });
        });
    });
}

/**
 * Premium Scroll Effects
 */
function initializePremiumScrollEffects() {
    let ticking = false;

    function updateScrollEffects() {
        const scrolled = window.pageYOffset;

        // Navbar effects
        const navbar = document.getElementById('mainNavbar');
        if (navbar) {
            if (scrolled > 100) {
                navbar.classList.add('scrolled');
            } else {
                navbar.classList.remove('scrolled');
            }
        }

        // Parallax elements
        const parallaxElements = document.querySelectorAll('[data-parallax]');
        parallaxElements.forEach(element => {
            const speed = element.dataset.parallax || 0.5;
            const yPos = -(scrolled * speed);
            element.style.transform = `translateY(${yPos}px)`;
        });

        ticking = false;
    }

    window.addEventListener('scroll', () => {
        if (!ticking) {
            requestAnimationFrame(updateScrollEffects);
            ticking = true;
        }
    });
}

/**
 * Intersection Observer for Performance
 */
function initializeIntersectionObserver() {
    const observerOptions = {
        threshold: 0.1,
        rootMargin: '50px'
    };

    const observer = new IntersectionObserver((entries) => {
        entries.forEach(entry => {
            if (entry.isIntersecting) {
                entry.target.classList.add('in-view');

                // Trigger animations
                if (entry.target.hasAttribute('data-animate')) {
                    entry.target.style.animation = entry.target.dataset.animate;
                }
            }
        });
    }, observerOptions);

    // Observe elements
    const elementsToObserve = document.querySelectorAll(
        '.luxury-card, .luxury-room-card, .accommodation-card, .testimonial-card'
    );

    elementsToObserve.forEach(el => observer.observe(el));
}

/**
 * Preload Optimizations
 */
function initializePreloadOptimizations() {
    // Preload critical images
    const criticalImages = [
        'assets/images/hero-bg.jpg',
        'assets/images/default-room.jpg'
    ];

    criticalImages.forEach(src => {
        const link = document.createElement('link');
        link.rel = 'preload';
        link.as = 'image';
        link.href = src;
        document.head.appendChild(link);
    });

    // Lazy load non-critical images
    const lazyImages = document.querySelectorAll('img[data-src]');
    const imageObserver = new IntersectionObserver((entries) => {
        entries.forEach(entry => {
            if (entry.isIntersecting) {
                const img = entry.target;
                img.src = img.dataset.src;
                img.classList.remove('lazy');
                imageObserver.unobserve(img);
            }
        });
    });

    lazyImages.forEach(img => imageObserver.observe(img));
}

// Add CSS for premium animations
const premiumStyles = `
    @keyframes ripple {
        to {
            transform: scale(4);
            opacity: 0;
        }
    }

    @keyframes heartBeat {
        0% { transform: scale(1); }
        14% { transform: scale(1.3); }
        28% { transform: scale(1); }
        42% { transform: scale(1.3); }
        70% { transform: scale(1); }
    }

    @keyframes fadeInUp {
        from {
            opacity: 0;
            transform: translateY(30px);
        }
        to {
            opacity: 1;
            transform: translateY(0);
        }
    }

    .premium-gallery-modal {
        position: fixed;
        top: 0;
        left: 0;
        width: 100%;
        height: 100%;
        background: rgba(0, 0, 0, 0.9);
        z-index: 9999;
        opacity: 0;
        transition: opacity 0.3s ease;
    }

    .gallery-modal-overlay {
        width: 100%;
        height: 100%;
        display: flex;
        align-items: center;
        justify-content: center;
        padding: 2rem;
    }

    .gallery-modal-content {
        background: white;
        border-radius: 1rem;
        max-width: 900px;
        width: 100%;
        max-height: 80vh;
        overflow: hidden;
        transform: scale(0.9);
        transition: transform 0.3s ease;
    }

    .gallery-header {
        display: flex;
        justify-content: space-between;
        align-items: center;
        padding: 1.5rem;
        border-bottom: 1px solid #eee;
    }

    .gallery-close {
        background: none;
        border: none;
        font-size: 1.5rem;
        cursor: pointer;
        color: #666;
    }

    .gallery-main-image {
        height: 400px;
        overflow: hidden;
    }

    .gallery-main-image img {
        width: 100%;
        height: 100%;
        object-fit: cover;
    }

    .gallery-thumbnails {
        display: flex;
        gap: 0.5rem;
        padding: 1rem;
        overflow-x: auto;
    }

    .thumbnail {
        width: 80px;
        height: 60px;
        border-radius: 0.5rem;
        overflow: hidden;
        cursor: pointer;
        opacity: 0.7;
        transition: opacity 0.3s ease;
    }

    .thumbnail.active,
    .thumbnail:hover {
        opacity: 1;
    }

    .thumbnail img {
        width: 100%;
        height: 100%;
        object-fit: cover;
    }
`;

// Inject premium styles
const styleSheet = document.createElement('style');
styleSheet.textContent = premiumStyles;
document.head.appendChild(styleSheet);

// Export functions for use in other scripts
window.EvitaHotel = {
    showAlert,
    formatCurrency,
    calculateNights,
    validateEmail,
    validatePhone,
    showLoading,
    copyToClipboard,
    debounce,
    initializePremiumAnimations,
    initializeRoomCardInteractions,
    initializeSearchFilters,
    initializeWishlistFunctionality
};
