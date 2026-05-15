/**
 * Advanced Admin Header Management System
 * Principal Software Engineer Level Implementation
 */

class AdminNotificationSystem {
    constructor() {
        this.config = {
            updateInterval: 30000, // 30 seconds
            maxRetries: 3,
            retryDelay: 5000,
            endpoints: {
                notifications: '../admin/api/notifications.php?action=get_notifications',
                messages: '../admin/api/notifications.php?action=get_messages',
                settings: '../admin/api/notifications.php?action=get_settings',
                markRead: '../admin/api/notifications.php?action=mark_notification_read',
                toggleSetting: '../admin/api/notifications.php?action=toggle_setting',
                markAllRead: '../admin/api/notifications.php?action=mark_all_read'
            }
        };
        
        this.state = {
            notifications: [],
            messages: [],
            settings: {},
            lastUpdate: 0,
            isOnline: navigator.onLine,
            isLoading: false,
            retryCount: 0
        };
        
        this.elements = this.initializeElements();
        this.init();
    }
    
    initializeElements() {
        return {
            notificationBtn: document.getElementById('notificationsBtn'),
            messageBtn: document.getElementById('messagesBtn'),
            settingsBtn: document.getElementById('quickSettingsBtn'),
            notificationsList: document.getElementById('notificationsList'),
            messagesList: document.getElementById('messagesList'),
            settingsList: document.getElementById('settingsList'),
            notificationCount: document.getElementById('notificationCount'),
            messageCount: document.getElementById('messageCount'),
            markAllReadBtn: document.getElementById('markAllNotificationsRead')
        };
    }
    
    init() {
        this.setupEventListeners();
        this.setupNetworkMonitoring();
        this.loadInitialData();
        this.startPeriodicUpdates();
        this.setupVisibilityChangeHandler();
    }
    
    setupEventListeners() {
        // Dropdown click handlers
        this.elements.notificationBtn?.addEventListener('click', () => this.handleNotificationClick());
        this.elements.messageBtn?.addEventListener('click', () => this.handleMessageClick());
        this.elements.settingsBtn?.addEventListener('click', () => this.handleSettingsClick());
        
        // Global event delegation
        document.addEventListener('click', this.handleGlobalClick.bind(this));
        document.addEventListener('change', this.handleGlobalChange.bind(this));
        
        // Keyboard shortcuts
        document.addEventListener('keydown', this.handleKeyboardShortcuts.bind(this));
        
        if (this.elements.markAllReadBtn) {
            this.elements.markAllReadBtn.addEventListener('click', () => this.markAllNotificationsAsRead());
        }
    }
    
    setupNetworkMonitoring() {
        window.addEventListener('online', () => {
            this.state.isOnline = true;
            this.state.retryCount = 0;
            this.loadInitialData();
        });
        
        window.addEventListener('offline', () => {
            this.state.isOnline = false;
        });
    }
    
    setupVisibilityChangeHandler() {
        document.addEventListener('visibilitychange', () => {
            if (!document.hidden && this.state.isOnline) {
                this.loadInitialData();
            }
        });
    }
    
    async handleNotificationClick() {
        if (!this.state.isLoading) {
            await this.loadNotifications();
        }
    }
    
    async handleMessageClick() {
        await this.loadMessages();
    }
    
    async handleSettingsClick() {
        await this.loadSettings();
    }
    
    handleGlobalClick(event) {
        // Mark notification as read
        const notificationItem = event.target.closest('.notification-item');
        if (notificationItem) {
            this.markNotificationAsRead(notificationItem.dataset.id);
            notificationItem.classList.remove('unread');
        }
        
        // Mark all notifications as read
        if (event.target.id === 'markAllNotificationsRead') {
            this.markAllNotificationsAsRead();
        }
        
        // Mark all messages as read
        if (event.target.id === 'markAllMessagesRead') {
            this.markAllMessagesAsRead();
        }
    }
    
    handleGlobalChange(event) {
        // Setting toggle changes
        if (event.target.matches('.setting-control input[type="checkbox"]')) {
            this.toggleSetting(event.target);
        }
    }
    
    handleKeyboardShortcuts(event) {
        // Ctrl/Cmd + Shift + N for notifications
        if ((event.ctrlKey || event.metaKey) && event.shiftKey && event.key === 'N') {
            event.preventDefault();
            this.elements.notificationBtn?.click();
        }
        
        // Ctrl/Cmd + Shift + M for messages
        if ((event.ctrlKey || event.metaKey) && event.shiftKey && event.key === 'M') {
            event.preventDefault();
            this.elements.messageBtn?.click();
        }
    }
    
    async apiRequest(endpoint, options = {}) {
        const defaultOptions = {
            method: 'GET',
            headers: {
                'Content-Type': 'application/json',
                'X-Requested-With': 'XMLHttpRequest'
            }
        };
        
        const finalOptions = { ...defaultOptions, ...options };
        
        try {
            const response = await fetch(endpoint, finalOptions);
            
            if (!response.ok) {
                throw new Error(`HTTP ${response.status}: ${response.statusText}`);
            }
            
            const data = await response.json();
            this.state.retryCount = 0; // Reset retry count on success
            
            return data;
        } catch (error) {
            console.error('API Request failed:', error);
            
            if (this.state.retryCount < this.config.maxRetries) {
                this.state.retryCount++;
                await this.delay(this.config.retryDelay);
                return this.apiRequest(endpoint, options);
            }
            
            throw error;
        }
    }
    
    async loadNotifications() {
        if (!this.elements.notificationsList || this.state.isLoading) return;
        
        this.state.isLoading = true;
        this.showLoading();
        
        try {
            const data = await this.apiRequest(this.config.endpoints.notifications);
            
            if (data.success) {
                this.state.notifications = data.notifications;
                this.renderNotifications(data.notifications);
                this.updateNotificationCount(data.count);
                this.state.lastUpdate = Date.now();
                this.state.retryCount = 0;
            } else {
                throw new Error(data.error || 'Failed to load notifications');
            }
        } catch (error) {
            console.error('Error loading notifications:', error);
            this.showError(error.message);
            
            if (this.state.retryCount < this.config.maxRetries) {
                this.state.retryCount++;
                setTimeout(() => this.loadNotifications(), this.config.retryDelay);
            }
        } finally {
            this.state.isLoading = false;
        }
    }
    
    async loadMessages() {
        if (!this.elements.messagesList) return;
        
        this.showLoading(this.elements.messagesList);
        
        try {
            const data = await this.apiRequest(this.config.endpoints.messages);
            
            if (data.success) {
                this.state.messages = data.messages;
                this.renderMessages(data.messages);
                this.updateMessageCount(data.count);
            }
        } catch (error) {
            this.showError(this.elements.messagesList, 'Failed to load messages');
        }
    }
    
    async loadSettings() {
        try {
            const data = await this.apiRequest(this.config.endpoints.settings);
            
            if (data.success) {
                this.state.settings = data.settings;
                this.updateSettingsUI(data.settings);
            }
        } catch (error) {
            console.error('Failed to load settings:', error);
        }
    }
    
    renderNotifications(notifications) {
        if (!this.elements.notificationsList) return;
        
        if (!notifications || notifications.length === 0) {
            this.elements.notificationsList.innerHTML = `
                <div class="empty-state">
                    <i class="fas fa-bell-slash"></i>
                    <p>No new notifications</p>
                </div>
            `;
            return;
        }
        
        const html = notifications.map(notification => `
            <div class="notification-item ${notification.is_read ? '' : 'unread'}" data-id="${notification.id}">
                <div class="notification-content">
                    <div class="notification-icon ${notification.type}">
                        <i class="fas fa-${this.getNotificationIcon(notification.type)}"></i>
                    </div>
                    <div class="notification-text">
                        <div class="notification-title">${this.escapeHtml(notification.title)}</div>
                        <div class="notification-message">${this.escapeHtml(notification.message)}</div>
                        <div class="notification-meta">
                            <span class="notification-time">${this.timeAgo(notification.created_at)}</span>
                            ${notification.user_name ? `<span class="notification-user">by ${this.escapeHtml(notification.user_name)}</span>` : ''}
                        </div>
                    </div>
                </div>
            </div>
        `).join('');
        
        this.elements.notificationsList.innerHTML = html;
    }
    
    renderMessages(messages) {
        if (!this.elements.messagesList) return;
        
        if (messages.length === 0) {
            this.elements.messagesList.innerHTML = this.getEmptyState('envelope', 'No new messages');
            return;
        }
        
        const html = messages.map(message => this.createMessageHTML(message)).join('');
        this.elements.messagesList.innerHTML = html;
    }
    
    createNotificationHTML(notification) {
        return `
            <div class="notification-item ${notification.is_read ? '' : 'unread'}" 
                 data-type="${notification.type}" 
                 data-id="${notification.reference_id}">
                <div class="notification-content">
                    <div class="notification-icon ${notification.type}">
                        <i class="fas fa-${this.getNotificationIcon(notification.type)}"></i>
                    </div>
                    <div class="notification-text">
                        <div class="notification-title">${this.escapeHtml(notification.title)}</div>
                        <div class="notification-message">${this.escapeHtml(notification.message)}</div>
                        <div class="notification-time">${this.timeAgo(notification.created_at)}</div>
                    </div>
                </div>
            </div>
        `;
    }
    
    createMessageHTML(message) {
        return `
            <div class="message-item ${message.is_read ? '' : 'unread'}" 
                 data-type="${message.type}" 
                 data-id="${message.reference_id}">
                <div class="message-content">
                    <div class="message-icon ${message.type}">
                        <i class="fas fa-${this.getMessageIcon(message.type)}"></i>
                    </div>
                    <div class="message-text">
                        <div class="message-title">${this.escapeHtml(message.sender_name)}</div>
                        <div class="message-preview">${this.escapeHtml(message.subject)}</div>
                        <div class="message-time">${this.timeAgo(message.created_at)}</div>
                    </div>
                </div>
            </div>
        `;
    }
    
    updateSettingsUI(settings) {
        Object.entries(settings).forEach(([key, value]) => {
            const checkbox = document.getElementById(this.camelCase(key));
            if (checkbox) {
                checkbox.checked = value;
            }
        });
    }
    
    async toggleSetting(checkbox) {
        const setting = this.snakeCase(checkbox.id);
        const value = checkbox.checked;
        const originalValue = !value;
        
        try {
            const data = await this.apiRequest(this.config.endpoints.toggleSetting, {
                method: 'POST',
                body: JSON.stringify({ setting, value })
            });
            
            if (!data.success) {
                checkbox.checked = originalValue;
                this.showToast('Error updating setting', 'error');
            } else {
                this.showToast('Setting updated successfully', 'success');
            }
        } catch (error) {
            checkbox.checked = originalValue;
            this.showToast('Failed to update setting', 'error');
        }
    }
    
    async markNotificationAsRead(id) {
        try {
            const response = await fetch(this.config.endpoints.markRead, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                },
                body: JSON.stringify({ id })
            });
            
            if (!response.ok) {
                throw new Error(`HTTP ${response.status}: ${response.statusText}`);
            }
            
            const data = await response.json();
            
            if (!data.success) {
                throw new Error(data.error || 'Failed to mark notification as read');
            }
        } catch (error) {
            console.error('Error marking notification as read:', error);
        }
    }
    
    async markAllNotificationsAsRead() {
        try {
            const response = await fetch(this.config.endpoints.markAllRead, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json'
                }
            });
            
            if (!response.ok) {
                throw new Error(`HTTP ${response.status}: ${response.statusText}`);
            }
            
            const data = await response.json();
            
            if (data.success) {
                await this.loadNotifications();
            } else {
                throw new Error(data.error || 'Failed to mark all notifications as read');
            }
        } catch (error) {
            console.error('Error marking all notifications as read:', error);
        }
    }
    
    async markAllMessagesAsRead() {
        // Implementation for bulk marking
        await this.loadMessages();
    }
    
    updateNotificationCount(count) {
        if (this.elements.notificationCount) {
            if (count > 0) {
                this.elements.notificationCount.textContent = count > 99 ? '99+' : count;
                this.elements.notificationCount.style.display = 'inline';
            } else {
                this.elements.notificationCount.style.display = 'none';
            }
        }
    }
    
    updateMessageCount(count) {
        if (this.elements.messageCount) {
            if (count > 0) {
                this.elements.messageCount.textContent = count > 99 ? '99+' : count;
                this.elements.messageCount.style.display = 'inline';
            } else {
                this.elements.messageCount.style.display = 'none';
            }
        }
    }
    
    loadInitialData() {
        if (!this.state.isOnline) return;
        
        this.loadSettings();
        // Don't auto-load notifications/messages to avoid unnecessary requests
    }
    
    startPeriodicUpdates() {
        setInterval(() => {
            if (!this.state.isLoading && Date.now() - this.state.lastUpdate >= this.config.updateInterval) {
                this.loadNotifications();
            }
        }, this.config.updateInterval);
    }
    
    async updateCounts() {
        try {
            const [notificationsData, messagesData] = await Promise.all([
                this.apiRequest(this.config.endpoints.notifications),
                this.apiRequest(this.config.endpoints.messages)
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
    
    // Utility methods
    showLoading(container) {
        container.innerHTML = `
            <div class="loading-spinner">
                <i class="fas fa-spinner fa-spin"></i>
                <span>Loading...</span>
            </div>
        `;
    }
    
    showError(container, message) {
        container.innerHTML = `
            <div class="error-state">
                <i class="fas fa-exclamation-triangle"></i>
                <p>${message}</p>
                <button onclick="adminNotificationSystem.loadNotifications()" class="btn btn-sm btn-primary mt-2">
                    <i class="fas fa-sync-alt"></i> Retry
                </button>
            </div>
        `;
    }
    
    getEmptyState(icon, message) {
        return `
            <div class="empty-state">
                <i class="fas fa-${icon}"></i>
                <p>${message}</p>
            </div>
        `;
    }
    
    showToast(message, type = 'info') {
        // Simple toast implementation
        const toast = document.createElement('div');
        toast.className = `toast toast-${type}`;
        toast.textContent = message;
        document.body.appendChild(toast);
        
        setTimeout(() => {
            toast.remove();
        }, 3000);
    }
    
    getNotificationIcon(type) {
        const icons = {
            booking: 'calendar-check',
            payment: 'credit-card',
            system: 'cog',
            user: 'user',
            default: 'bell'
        };
        return icons[type] || icons.default;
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
        if (diffInSeconds < 3600) return `${Math.floor(diffInSeconds / 60)}m ago`;
        if (diffInSeconds < 86400) return `${Math.floor(diffInSeconds / 3600)}h ago`;
        if (diffInSeconds < 604800) return `${Math.floor(diffInSeconds / 86400)}d ago`;
        return date.toLocaleDateString();
    }
    
    escapeHtml(text) {
        const div = document.createElement('div');
        div.textContent = text;
        return div.innerHTML;
    }
    
    camelCase(str) {
        return str.replace(/_([a-z])/g, (match, letter) => letter.toUpperCase());
    }
    
    snakeCase(str) {
        return str.replace(/([A-Z])/g, '_$1').toLowerCase();
    }
    
    delay(ms) {
        return new Promise(resolve => setTimeout(resolve, ms));
    }
}

/**
 * Popup Manager for Admin Header
 * Ensures only one top-level popup is open at a time
 */
class PopupManager {
    constructor() {
        this.popups = {
            quickSettings: {
                trigger: document.getElementById('quickSettingsBtn'),
                dropdown: document.getElementById('settingsDropdown')
            },
            userMenu: {
                trigger: document.querySelector('.user-menu'),
                dropdown: document.querySelector('.user-dropdown')
            },
            notifications: {
                trigger: document.getElementById('notificationsBtn'),
                dropdown: document.getElementById('notificationsDropdown')
            },
            messages: {
                trigger: document.getElementById('messagesBtn'),
                dropdown: document.getElementById('messagesDropdown')
            }
        };
        
        console.log('PopupManager initialized with elements:', this.popups);
        
        this.init();
    }

    init() {
        this.setupEventListeners();
    }

    setupEventListeners() {
        // Quick settings trigger
        this.popups.quickSettings.trigger?.addEventListener('click', (e) => {
            console.log('Quick settings clicked');
            e.stopPropagation();
            this.closeAllPopupsExcept('quickSettings');
        });

        // User menu trigger
        this.popups.userMenu.trigger?.addEventListener('click', (e) => {
            console.log('User menu clicked');
            e.stopPropagation();
            this.closeAllPopupsExcept('userMenu');
            // Toggle user dropdown
            this.popups.userMenu.dropdown?.classList.toggle('show');
            console.log('User dropdown toggled, show class present:', this.popups.userMenu.dropdown?.classList.contains('show'));
        });

        // Notifications trigger
        this.popups.notifications.trigger?.addEventListener('click', (e) => {
            console.log('Notifications clicked');
            e.stopPropagation();
            this.closeAllPopupsExcept('notifications');
        });

        // Messages trigger
        this.popups.messages.trigger?.addEventListener('click', (e) => {
            console.log('Messages clicked');
            e.stopPropagation();
            this.closeAllPopupsExcept('messages');
        });

        // Close all popups when clicking outside
        document.addEventListener('click', () => {
            console.log('Document clicked - closing all popups');
            this.closeAllPopups();
        });

        // Close popups when clicking on their own dropdowns (optional, but prevents immediate closing)
        Object.values(this.popups).forEach(popup => {
            popup.dropdown?.addEventListener('click', (e) => {
                console.log('Dropdown clicked - stopping propagation');
                e.stopPropagation();
            });
        });
    }

    closeAllPopupsExcept(excludePopup) {
        console.log('Closing all popups except:', excludePopup);
        Object.keys(this.popups).forEach(popupName => {
            if (popupName !== excludePopup) {
                this.closePopup(popupName);
            }
        });
    }

    closeAllPopups() {
        console.log('Closing all popups');
        Object.keys(this.popups).forEach(popupName => {
            this.closePopup(popupName);
        });
    }

    closePopup(popupName) {
        console.log('Closing popup:', popupName);
        const popup = this.popups[popupName];
        if (!popup) {
            console.log('Popup not found:', popupName);
            return;
        }

        // Handle Bootstrap dropdowns
        if (popup.trigger?.hasAttribute('data-bs-toggle')) {
            console.log('Closing Bootstrap dropdown for:', popupName);
            try {
                const dropdown = bootstrap.Dropdown.getInstance(popup.trigger);
                if (dropdown) {
                    dropdown.hide();
                    console.log('Bootstrap dropdown hidden for:', popupName);
                }
            } catch (error) {
                console.error('Error closing Bootstrap dropdown:', error);
            }
        }

        // ALWAYS manually remove show class (fallback for all dropdown types)
        if (popup.dropdown?.classList.contains('show')) {
            console.log('Removing show class from dropdown:', popupName);
            popup.dropdown.classList.remove('show');
        }

        // Also remove show class from trigger if present
        popup.trigger?.classList.remove('show');

        // Remove active class from trigger
        popup.trigger?.classList.remove('active');
    }
}

// Initialize the notification system when the DOM is loaded
document.addEventListener('DOMContentLoaded', () => {
    // Debug: Check if Bootstrap is loaded
    if (typeof bootstrap === 'undefined') {
        console.error('Bootstrap is not loaded. Notifications may not work properly.');
    }

    // Initialize the notification system
    window.adminNotificationSystem = new AdminNotificationSystem();
    console.log('AdminNotificationSystem initialized');

    // Initialize Popup Manager
    window.popupManager = new PopupManager();
    console.log('PopupManager initialized');
});
