<!-- Admin Footer -->
<footer class="bg-dark text-light py-4 mt-5">
    <div class="container-fluid">
        <div class="row align-items-center">
            <div class="col-md-6">
                <p class="mb-0">
                    <i class="fas fa-hotel me-2"></i>
                    <strong>Hotel Management System</strong> - Admin Panel
                </p>
                <small class="text-muted">
                    © <?php echo date('Y'); ?> All rights reserved. Built with excellence.
                </small>
            </div>
            <div class="col-md-6 text-md-end">
                <div class="d-flex justify-content-md-end align-items-center gap-3">
                    <small class="text-muted">
                        <i class="fas fa-clock me-1"></i>
                        Last updated: <?php echo date('M j, Y g:i A'); ?>
                    </small>
                    <div class="d-flex gap-2">
                        <a href="#" class="text-light" title="Help">
                            <i class="fas fa-question-circle"></i>
                        </a>
                        <a href="#" class="text-light" title="Support">
                            <i class="fas fa-life-ring"></i>
                        </a>
                        <a href="#" class="text-light" title="Documentation">
                            <i class="fas fa-book"></i>
                        </a>
                    </div>
                </div>
            </div>
        </div>
    </div>
</footer>

<style>
    footer {
        border-top: 1px solid rgba(255, 255, 255, 0.1);
    }
    
    footer a {
        transition: all 0.2s ease;
    }
    
    footer a:hover {
        color: var(--luxury-gold) !important;
        transform: translateY(-1px);
    }
</style>

<!-- Bootstrap JS -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<!-- AOS Animation -->
<script src="https://unpkg.com/aos@2.3.1/dist/aos.js"></script>
<!-- Custom JS -->
<script src="../assets/js/main.js"></script>

<!-- Admin Header Functionality -->
<script>
    // Initialize AOS
    AOS.init({
        duration: 800,
        easing: 'ease-out-cubic',
        once: true,
        offset: 50
    });

    // Sidebar functionality
    const sidebar = document.getElementById('sidebar');
    const sidebarToggle = document.getElementById('sidebarToggle');
    const mobileSidebarToggle = document.getElementById('mobileSidebarToggle');

    if (sidebarToggle) {
        sidebarToggle.addEventListener('click', function() {
            sidebar.classList.toggle('collapsed');
        });
    }

    if (mobileSidebarToggle) {
        mobileSidebarToggle.addEventListener('click', function() {
            sidebar.classList.toggle('open');
        });
    }

    // Close sidebar when clicking outside on mobile
    document.addEventListener('click', function(e) {
        if (window.innerWidth <= 768) {
            if (!sidebar.contains(e.target) && !mobileSidebarToggle.contains(e.target)) {
                sidebar.classList.remove('open');
            }
        }
    });

    // Close sidebar on window resize if mobile
    window.addEventListener('resize', function() {
        if (window.innerWidth > 768) {
            sidebar.classList.remove('open');
        }
    });

    // User Menu Dropdown Functionality
    document.addEventListener('DOMContentLoaded', function() {
        // Get elements with null checks
        const userMenuToggle = document.getElementById('userMenuToggle');
        const userDropdown = document.getElementById('userDropdown');
        const dropdownArrow = document.getElementById('dropdownArrow');

        // Only proceed if all elements exist
        if (!userMenuToggle || !userDropdown || !dropdownArrow) {
            console.error('User menu elements not found');
            return;
        }

        // Toggle dropdown on click
        userMenuToggle.addEventListener('click', function(e) {
            e.preventDefault();
            e.stopPropagation();

            const isVisible = userDropdown.classList.contains('show');

            if (isVisible) {
                userDropdown.classList.remove('show');
                dropdownArrow.style.transform = 'rotate(0deg)';
            } else {
                userDropdown.classList.add('show');
                dropdownArrow.style.transform = 'rotate(180deg)';
            }
        });

        // Close dropdown when clicking outside
        document.addEventListener('click', function(e) {
            if (userMenuToggle && userDropdown && !userMenuToggle.contains(e.target)) {
                userDropdown.classList.remove('show');
                if (dropdownArrow) {
                    dropdownArrow.style.transform = 'rotate(0deg)';
                }
            }
        });

        // Prevent dropdown from closing when clicking inside it
        if (userDropdown) {
            userDropdown.addEventListener('click', function(e) {
                e.stopPropagation();
            });
        }

        // Close dropdown when pressing Escape key
        document.addEventListener('keydown', function(e) {
            if (e.key === 'Escape' && userDropdown && dropdownArrow) {
                userDropdown.classList.remove('show');
                dropdownArrow.style.transform = 'rotate(0deg)';
            }
        });

        // Add click handlers for dropdown items
        const dropdownItems = userDropdown.querySelectorAll('.dropdown-item');
        dropdownItems.forEach(item => {
            item.addEventListener('click', function(e) {
                // Close dropdown when item is clicked (except for logout)
                if (!this.classList.contains('logout')) {
                    userDropdown.classList.remove('show');
                    dropdownArrow.style.transform = 'rotate(0deg)';
                }
            });
        });

        // Debug logging
        console.log('User menu initialized successfully');
        console.log('Elements found:', {
            userMenuToggle: !!userMenuToggle,
            userDropdown: !!userDropdown,
            dropdownArrow: !!dropdownArrow
        });
    });

    // Admin Header Manager Class
    class AdminHeaderManager {
        constructor() {
            this.notificationBtn = document.getElementById('notificationsBtn');
            this.messageBtn = document.getElementById('messagesBtn');
            this.settingsBtn = document.getElementById('quickSettingsBtn');
            this.lastUpdate = 0;
            this.updateInterval = 30000; // 30 seconds

            this.init();
        }

        init() {
            this.setupEventListeners();
            this.loadInitialData();
            this.startPeriodicUpdates();
        }

        setupEventListeners() {
            // Notifications
            if (this.notificationBtn) {
                this.notificationBtn.addEventListener('click', () => {
                    this.loadNotifications();
                });
            }

            // Messages
            if (this.messageBtn) {
                this.messageBtn.addEventListener('click', () => {
                    this.loadMessages();
                });
            }

            // Settings
            if (this.settingsBtn) {
                this.settingsBtn.addEventListener('click', () => {
                    this.loadSettings();
                });
            }

            // Mark all as read buttons
            document.addEventListener('click', (e) => {
                if (e.target.id === 'markAllNotificationsRead') {
                    this.markAllNotificationsRead();
                }
                if (e.target.id === 'markAllMessagesRead') {
                    this.markAllMessagesRead();
                }
            });

            // Setting toggles
            document.addEventListener('change', (e) => {
                if (e.target.matches('.setting-control input[type="checkbox"]')) {
                    this.toggleSetting(e.target);
                }
            });
        }

        async loadNotifications() {
            const dropdown = document.getElementById('notificationsList');
            if (!dropdown) return;

            try {
                const response = await fetch('api/notifications.php?action=get_notifications');
                const data = await response.json();

                if (data.success) {
                    this.renderNotifications(data.notifications);
                    this.updateNotificationCount(data.count);
                }
            } catch (error) {
                console.error('Error loading notifications:', error);
                dropdown.innerHTML = '<div class="empty-state"><i class="fas fa-exclamation-triangle"></i><p>Error loading notifications</p></div>';
            }
        }

        async loadMessages() {
            const dropdown = document.getElementById('messagesList');
            if (!dropdown) return;

            try {
                const response = await fetch('api/notifications.php?action=get_messages');
                const data = await response.json();

                if (data.success) {
                    this.renderMessages(data.messages);
                    this.updateMessageCount(data.count);
                }
            } catch (error) {
                console.error('Error loading messages:', error);
                dropdown.innerHTML = '<div class="empty-state"><i class="fas fa-exclamation-triangle"></i><p>Error loading messages</p></div>';
            }
        }

        async loadSettings() {
            try {
                const response = await fetch('api/notifications.php?action=get_settings');
                const data = await response.json();

                if (data.success) {
                    this.updateSettingsUI(data.settings);
                }
            } catch (error) {
                console.error('Error loading settings:', error);
            }
        }

        renderNotifications(notifications) {
            const container = document.getElementById('notificationsList');
            if (!container) return;

            if (notifications.length === 0) {
                container.innerHTML = '<div class="empty-state"><i class="fas fa-bell"></i><p>No new notifications</p></div>';
                return;
            }

            const html = notifications.map(notification => `
                <div class="notification-item ${notification.is_read ? '' : 'unread'}" data-type="${notification.type}" data-id="${notification.reference_id}">
                    <div class="notification-content">
                        <div class="notification-icon ${notification.type}">
                            <i class="fas fa-${this.getNotificationIcon(notification.type)}"></i>
                        </div>
                        <div class="notification-text">
                            <div class="notification-title">${notification.title}</div>
                            <div class="notification-message">${notification.message}</div>
                            <div class="notification-time">${this.timeAgo(notification.created_at)}</div>
                        </div>
                    </div>
                </div>
            `).join('');

            container.innerHTML = html;

            // Add click handlers
            container.querySelectorAll('.notification-item').forEach(item => {
                item.addEventListener('click', () => {
                    this.markNotificationAsRead(item.dataset.type, item.dataset.id);
                    item.classList.remove('unread');
                });
            });
        }

        renderMessages(messages) {
            const container = document.getElementById('messagesList');
            if (!container) return;

            if (messages.length === 0) {
                container.innerHTML = '<div class="empty-state"><i class="fas fa-envelope"></i><p>No new messages</p></div>';
                return;
            }

            const html = messages.map(message => `
                <div class="message-item ${message.is_read ? '' : 'unread'}" data-type="${message.type}" data-id="${message.reference_id}">
                    <div class="message-content">
                        <div class="message-icon ${message.type}">
                            <i class="fas fa-${this.getMessageIcon(message.type)}"></i>
                        </div>
                        <div class="message-text">
                            <div class="message-title">${message.sender_name}</div>
                            <div class="message-preview">${message.subject}</div>
                            <div class="message-time">${this.timeAgo(message.created_at)}</div>
                        </div>
                    </div>
                </div>
            `).join('');

            container.innerHTML = html;
        }

        updateSettingsUI(settings) {
            Object.keys(settings).forEach(key => {
                const checkbox = document.getElementById(this.camelCase(key));
                if (checkbox) {
                    checkbox.checked = settings[key];
                }
            });
        }

        async toggleSetting(checkbox) {
            const setting = this.snakeCase(checkbox.id);
            const value = checkbox.checked;

            try {
                const response = await fetch('api/notifications.php?action=toggle_setting', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                    },
                    body: JSON.stringify({ setting, value })
                });

                const data = await response.json();
                if (!data.success) {
                    checkbox.checked = !value; // Revert on error
                    console.error('Error updating setting:', data.error);
                }
            } catch (error) {
                checkbox.checked = !value; // Revert on error
                console.error('Error updating setting:', error);
            }
        }

        async markNotificationAsRead(type, id) {
            try {
                await fetch('api/notifications.php?action=mark_notification_read', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                    },
                    body: JSON.stringify({ type, id })
                });
            } catch (error) {
                console.error('Error marking notification as read:', error);
            }
        }

        async markAllNotificationsRead() {
            // Implementation for marking all notifications as read
            this.loadNotifications();
        }

        async markAllMessagesRead() {
            // Implementation for marking all messages as read
            this.loadMessages();
        }

        updateNotificationCount(count) {
            const badge = document.getElementById('notificationCount');
            if (badge) {
                if (count > 0) {
                    badge.textContent = count;
                    badge.style.display = 'inline';
                } else {
                    badge.style.display = 'none';
                }
            }
        }

        updateMessageCount(count) {
            const badge = document.getElementById('messageCount');
            if (badge) {
                if (count > 0) {
                    badge.textContent = count;
                    badge.style.display = 'inline';
                } else {
                    badge.style.display = 'none';
                }
            }
        }

        loadInitialData() {
            // Load settings on page load
            this.loadSettings();
        }

        startPeriodicUpdates() {
            setInterval(() => {
                // Update counts periodically
                this.updateCounts();
            }, this.updateInterval);
        }

        async updateCounts() {
            try {
                const [notificationsResponse, messagesResponse] = await Promise.all([
                    fetch('api/notifications.php?action=get_notifications'),
                    fetch('api/notifications.php?action=get_messages')
                ]);

                const [notificationsData, messagesData] = await Promise.all([
                    notificationsResponse.json(),
                    messagesResponse.json()
                ]);

                if (notificationsData.success) {
                    this.updateNotificationCount(notificationsData.count);
                }

                if (messagesData.success) {
                    this.updateMessageCount(messagesData.count);
                }
            } catch (error) {
                console.error('Error updating counts:', error);
            }
        }

        getNotificationIcon(type) {
            const icons = {
                booking: 'calendar-plus',
                review: 'star',
                payment: 'credit-card',
                system: 'cog'
            };
            return icons[type] || 'bell';
        }

        getMessageIcon(type) {
            const icons = {
                guest_inquiry: 'user',
                review_response: 'star',
                system: 'cog'
            };
            return icons[type] || 'envelope';
        }

        timeAgo(dateString) {
            const now = new Date();
            const date = new Date(dateString);
            const diffInSeconds = Math.floor((now - date) / 1000);

            if (diffInSeconds < 60) return 'just now';
            if (diffInSeconds < 3600) return `${Math.floor(diffInSeconds / 60)} minutes ago`;
            if (diffInSeconds < 86400) return `${Math.floor(diffInSeconds / 3600)} hours ago`;
            return `${Math.floor(diffInSeconds / 86400)} days ago`;
        }

        camelCase(str) {
            return str.replace(/_([a-z])/g, (match, letter) => letter.toUpperCase());
        }

        snakeCase(str) {
            return str.replace(/([A-Z])/g, '_$1').toLowerCase();
        }
    }

    // Initialize Admin Header Manager
    const adminHeader = new AdminHeaderManager();

    // Auto-hide alerts after 5 seconds
    setTimeout(function() {
        const alerts = document.querySelectorAll('.alert');
        alerts.forEach(function(alert) {
            const bsAlert = new bootstrap.Alert(alert);
            bsAlert.close();
        });
    }, 5000);
</script>
</body>
</html>
