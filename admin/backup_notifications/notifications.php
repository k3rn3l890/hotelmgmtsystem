<?php
// notifications.php
require_once '../config/config.php';
require_once '../config/database.php';

// Start session and check for admin access
requireLogin();
requireAdmin();

$page_title = 'Notifications';
$active_menu = 'notifications';

// Include header
include 'includes/admin_header.php';
?>

<!-- Executive Content Wrapper -->
<div class="content-wrapper executive-content">
    <!-- Page Header -->
    <div class="page-header d-flex justify-content-between align-items-center">
        <div class="page-title">
            <h1>
                <i class="fas fa-bell text-luxury-gold"></i>
                <span>Notifications</span>
                <small class="text-muted d-block mt-1">Manage and monitor system notifications</small>
            </h1>
        </div>
        <div class="page-actions">
            <button id="markAllReadBtn" class="btn btn-luxury-gold btn-sm mr-2">
                <i class="fas fa-check-double mr-1"></i> Mark All as Read
            </button>
            <button id="clearAllBtn" class="btn btn-outline-danger btn-sm">
                <i class="far fa-trash-alt mr-1"></i> Clear All
            </button>
        </div>
    </div>

    <!-- Main Content -->
    <section class="content">
        <div class="container-fluid">
            <div class="row">
                <!-- Enhanced Filter Sidebar -->
                <div class="col-lg-3 col-md-4">
                    <div class="card executive-card h-100">
                        <!-- Sidebar Header -->
                        <div class="card-header bg-luxury-dark text-white d-flex justify-content-between align-items-center">
                            <h3 class="card-title mb-0">
                                <i class="fas fa-filter text-luxury-gold"></i>
                                <span>Filters</span>
                            </h3>
                            <button class="btn btn-sm btn-outline-light" id="refreshNotifications">
                                <i class="fas fa-sync-alt"></i>
                            </button>
                        </div>
                        
                        <div class="card-body p-0">
                            <!-- Search Box -->
                            <div class="p-3 border-bottom">
                                <div class="input-group input-group-sm">
                                    <input type="text" id="searchInput" class="form-control form-control-sm" placeholder="Search notifications...">
                                    <button class="btn btn-luxury-gold" type="button" id="searchButton">
                                        <i class="fas fa-search"></i>
                                    </button>
                                </div>
                            </div>
                            
                            <!-- Filter Sections -->
                            <div class="filter-section">
                                <div class="filter-header d-flex justify-content-between align-items-center px-3 pt-3">
                                    <h6 class="text-uppercase text-muted small mb-0">Quick Filters</h6>
                                </div>
                                <ul class="nav nav-pills flex-column nav-luxury">
                                    <li class="nav-item">
                                        <a href="#" class="nav-link d-flex justify-content-between align-items-center active" data-type="all">
                                            <span><i class="fas fa-inbox mr-2"></i> All Notifications</span>
                                            <span class="badge badge-pill bg-luxury-gold" id="all-count">0</span>
                                        </a>
                                    </li>
                                    <li class="nav-item">
                                        <a href="#" class="nav-link d-flex justify-content-between align-items-center" data-type="unread">
                                            <span><i class="fas fa-envelope mr-2"></i> Unread</span>
                                            <span class="badge badge-pill bg-danger" id="unread-count">0</span>
                                        </a>
                                    </li>
                                </ul>
                            </div>
                            
                            <div class="filter-section border-top">
                                <div class="filter-header d-flex justify-content-between align-items-center px-3 pt-3">
                                    <h6 class="text-uppercase text-muted small mb-0">By Type</h6>
                                </div>
                                <ul class="nav nav-pills flex-column nav-luxury">
                                    <li class="nav-item">
                                        <a href="#" class="nav-link d-flex justify-content-between align-items-center" data-type="booking">
                                            <span><i class="fas fa-calendar-check mr-2"></i> Bookings</span>
                                            <span class="badge badge-pill bg-primary" id="booking-count">0</span>
                                        </a>
                                    </li>
                                    <li class="nav-item">
                                        <a href="#" class="nav-link d-flex justify-content-between align-items-center" data-type="payment">
                                            <span><i class="fas fa-credit-card mr-2"></i> Payments</span>
                                            <span class="badge badge-pill bg-success" id="payment-count">0</span>
                                        </a>
                                    </li>
                                    <li class="nav-item">
                                        <a href="#" class="nav-link d-flex justify-content-between align-items-center" data-type="review">
                                            <span><i class="fas fa-star mr-2"></i> Reviews</span>
                                            <span class="badge badge-pill bg-warning" id="review-count">0</span>
                                        </a>
                                    </li>
                                    <li class="nav-item">
                                        <a href="#" class="nav-link d-flex justify-content-between align-items-center" data-type="system">
                                            <span><i class="fas fa-cog mr-2"></i> System</span>
                                            <span class="badge badge-pill bg-secondary" id="system-count">0</span>
                                        </a>
                                    </li>
                                </ul>
                            </div>
                            
                            <!-- Date Range Filter -->
                            <div class="filter-section border-top p-3">
                                <h6 class="text-uppercase text-muted small mb-2">Date Range</h6>
                                <div class="btn-group w-100 mb-2" role="group">
                                    <button type="button" class="btn btn-outline-secondary btn-sm" data-days="7">7d</button>
                                    <button type="button" class="btn btn-outline-secondary btn-sm active" data-days="30">30d</button>
                                    <button type="button" class="btn btn-outline-secondary btn-sm" data-days="90">90d</button>
                                    <button type="button" class="btn btn-outline-secondary btn-sm" data-days="365">1y</button>
                                </div>
                            </div>
                        </div>
                        
                        <!-- Sidebar Footer -->
                        <div class="card-footer bg-light p-2 border-top">
                            <button class="btn btn-block btn-sm btn-outline-danger" id="clearFilters">
                                <i class="fas fa-times-circle mr-1"></i> Clear All Filters
                            </button>
                        </div>
                    </div>
                </div>

                <!-- Notifications List -->
                <!-- Main Content Area -->
                <div class="col-lg-9 col-md-8">
                    <div class="card executive-card h-100">
                        <!-- Card Header with Actions -->
                        <div class="card-header bg-luxury-dark text-white d-flex justify-content-between align-items-center">
                            <h3 class="card-title mb-0">
                                <i class="fas fa-bell text-luxury-gold"></i>
                                <span>Recent Notifications</span>
                                <small class="d-block d-md-inline-block text-muted font-weight-normal mt-1 mt-md-0 ml-md-3" id="activeFilter">
                                    <i class="fas fa-filter"></i> Showing: All Notifications
                                </small>
                            </h3>
                            <div class="d-flex align-items-center">
                                <div class="btn-group btn-group-sm mr-2" role="group">
                                    <button type="button" class="btn btn-outline-light active" id="sortNewest">
                                        <i class="fas fa-sort-amount-down mr-1"></i> Newest
                                    </button>
                                    <button type="button" class="btn btn-outline-light" id="sortOldest">
                                        <i class="fas fa-sort-amount-up mr-1"></i> Oldest
                                    </button>
                                </div>
                                <div class="dropdown ml-2">
                                    <button class="btn btn-outline-light btn-sm dropdown-toggle" type="button" id="bulkActions" data-bs-toggle="dropdown" aria-expanded="false">
                                        <i class="fas fa-tasks mr-1"></i> Bulk Actions
                                    </button>
                                    <ul class="dropdown-menu dropdown-menu-end" aria-labelledby="bulkActions">
                                        <li><a class="dropdown-item" href="#" id="markSelectedRead"><i class="far fa-check-circle mr-2"></i>Mark as Read</a></li>
                                        <li><a class="dropdown-item" href="#" id="deleteSelected"><i class="far fa-trash-alt mr-2"></i>Delete Selected</a></li>
                                        <li><hr class="dropdown-divider"></li>
                                        <li><a class="dropdown-item text-danger" href="#" id="clearAll"><i class="fas fa-broom mr-2"></i>Clear All Notifications</a></li>
                                    </ul>
                                </div>
                            </div>
                        </div>
                        
                        <!-- Notifications Table -->
                        <div class="card-body p-0">
                            <div class="table-responsive">
                                <table class="table table-hover table-borderless mb-0">
                                    <thead class="bg-light">
                                        <tr>
                                            <th width="40" class="border-0">
                                                <div class="custom-control custom-checkbox">
                                                    <input type="checkbox" class="custom-control-input" id="selectAll">
                                                    <label class="custom-control-label" for="selectAll"></label>
                                                </div>
                                            </th>
                                            <th class="border-0">Notification</th>
                                            <th width="120" class="text-center border-0">Type</th>
                                            <th width="150" class="text-center border-0">Date</th>
                                            <th width="100" class="text-center border-0">Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody id="notificationsList">
                                        <!-- Loading State -->
                                        <tr>
                                            <td colspan="5" class="text-center py-5">
                                                <div class="spinner-border text-luxury-gold" role="status">
                                                    <span class="sr-only">Loading...</span>
                                                </div>
                                                <p class="mt-3 mb-0 text-muted">Loading your notifications...</p>
                                            </td>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>
                            
                            <!-- Empty State -->
                            <div id="emptyState" class="text-center py-5 d-none">
                                <div class="empty-state-icon mb-3">
                                    <i class="far fa-bell-slash fa-3x text-muted"></i>
                                </div>
                                <h5 class="mb-2">No notifications found</h5>
                                <p class="text-muted mb-4">When you get new notifications, they'll appear here.</p>
                                <button class="btn btn-luxury-gold" id="resetFilters">
                                    <i class="fas fa-sync-alt mr-2"></i>Reset Filters
                                </button>
                            </div>
                        </div>
                        
                        <!-- Card Footer with Pagination -->
                        <div class="card-footer bg-white d-flex flex-column flex-md-row justify-content-between align-items-center py-3">
                            <div class="text-muted small mb-2 mb-md-0" id="showingText">
                                Showing <span id="startCount" class="font-weight-bold">0</span> to 
                                <span id="endCount" class="font-weight-bold">0</span> of 
                                <span id="totalCount" class="font-weight-bold">0</span> notifications
                            </div>
                            <nav aria-label="Notifications pagination" class="mt-2 mt-md-0">
                                <ul class="pagination pagination-sm mb-0" id="pagination">
                                    <!-- Pagination will be generated here -->
                                </ul>
                            </nav>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>
</div>

<!-- Notification Item Template (Hidden) -->
<template id="notificationTemplate">
    <tr class="notification-item">
        <td class="align-middle" style="width: 60px; text-align: center;">
            <div class="notification-icon">
                <i class="fas fa-bell"></i>
            </div>
        </td>
        <td class="align-middle">
            <div class="d-flex flex-column">
                <div class="notification-title font-weight-bold"></div>
                <div class="notification-message text-muted small"></div>
                <div class="notification-time text-muted small mt-1">
                    <i class="far fa-clock mr-1"></i>
                    <span class="time-ago"></span>
                </div>
            </div>
        </td>
        <td class="align-middle text-right" style="width: 100px;">
            <div class="btn-group btn-group-sm">
                <button type="button" class="btn btn-sm btn-outline-success mark-read" data-id="" title="Mark as Read">
                    <i class="far fa-check"></i>
                </button>
                <button type="button" class="btn btn-sm btn-outline-danger delete-notification" data-id="" title="Delete">
                    <i class="far fa-trash-alt"></i>
                </button>
            </div>
        </td>
    </tr>
</template>

<?php include 'includes/admin_footer.php'; ?>

<!-- Page specific script -->
<script>
$(document).ready(function() {
    let currentPage = 1;
    let currentType = 'all';
    let searchQuery = '';
    const itemsPerPage = 10;
    
    // Initialize the page
    loadNotifications();
    
    // Filter by type
    $('.nav-link[data-type]').on('click', function(e) {
        e.preventDefault();
        $('.nav-link[data-type]').removeClass('active');
        $(this).addClass('active');
        currentType = $(this).data('type');
        currentPage = 1; // Reset to first page
        loadNotifications();
    });
    
    // Search functionality
    let searchTimer;
    $('#searchInput').on('input', function() {
        clearTimeout(searchTimer);
        searchTimer = setTimeout(() => {
            searchQuery = $(this).val();
            currentPage = 1; // Reset to first page
            loadNotifications();
        }, 500);
    });
    
    // Mark all as read
    $('#markAllReadBtn').on('click', function() {
        if (confirm('Are you sure you want to mark all notifications as read?')) {
            $.post('ajax/notifications.php', { action: 'mark_all_read' }, function(response) {
                if (response.success) {
                    showAlert('success', response.message);
                    loadNotifications();
                } else {
                    showAlert('danger', response.message || 'An error occurred');
                }
            }).fail(function() {
                showAlert('danger', 'Failed to update notifications');
            });
        }
    });
    
    // Clear all notifications
    $('#clearAllBtn').on('click', function() {
        if (confirm('Are you sure you want to delete all notifications? This cannot be undone.')) {
            $.post('ajax/notifications.php', { action: 'clear_all' }, function(response) {
                if (response.success) {
                    showAlert('success', response.message);
                    loadNotifications();
                } else {
                    showAlert('danger', response.message || 'An error occurred');
                }
            }).fail(function() {
                showAlert('danger', 'Failed to clear notifications');
            });
        }
    });
    
    // Load notifications
    function loadNotifications() {
        const $notificationsList = $('#notificationsList');
        $notificationsList.html(`
            <tr>
                <td class="text-center py-5">
                    <div class="spinner-border text-primary" role="status">
                        <span class="sr-only">Loading...</span>
                    </div>
                    <p class="mt-2">Loading notifications...</p>
                </td>
            </tr>
        `);
        
        // Build URL with query parameters
        let url = `ajax/notifications.php?page=${currentPage}&limit=${itemsPerPage}`;
        if (currentType !== 'all') {
            url += `&type=${currentType}`;
        }
        
        // Add search query if provided
        if (searchQuery) {
            url += `&search=${encodeURIComponent(searchQuery)}`;
        }
        
        // Fetch notifications
        $.getJSON(url, function(response) {
            if (response.success) {
                updateNotificationsList(response.data);
                updatePagination(response.pagination);
                updateNotificationCounts(response.pagination);
            } else {
                showAlert('danger', response.message || 'Failed to load notifications');
            }
        }).fail(function() {
            showAlert('danger', 'Failed to connect to the server');
        });
    }
    
    // Update notifications list
    function updateNotificationsList(notifications) {
        const $notificationsList = $('#notificationsList');
        const $template = $('#notificationTemplate');
        
        if (notifications.length === 0) {
            $notificationsList.html(`
                <tr>
                    <td class="text-center py-5">
                        <i class="far fa-bell-slash fa-3x text-muted mb-3"></i>
                        <p>No notifications found</p>
                    </td>
                </tr>
            `);
            return;
        }
        
        $notificationsList.empty();
        
        notifications.forEach(notification => {
            const $item = $($template.html());
            
            // Set notification data
            $item.find('.notification-title').text(notification.title || 'Notification');
            $item.find('.notification-message').text(notification.message);
            $item.find('.time-ago').text(notification.time_ago || 'Just now');
            
            // Set data attributes
            $item.attr('data-id', notification.notification_id);
            $item.attr('data-type', notification.type || 'other');
            
            // Update read status
            if (notification.is_read) {
                $item.addClass('read');
                $item.find('.mark-read i.fa-star').addClass('d-none');
                $item.find('.mark-read i.fa-check-circle').addClass('d-none');
            } else {
                $item.addClass('unread font-weight-bold');
                $item.find('.mark-read i.fa-star').removeClass('d-none');
                $item.find('.mark-read i.fa-check-circle').removeClass('d-none');
            }
            
            // Set type icon
            let iconClass = 'fa-bell';
            switch(notification.type) {
                case 'booking':
                    iconClass = 'fa-calendar-check';
                    $item.find('.notification-title').prepend('<i class="fas ' + iconClass + ' text-primary mr-1"></i> ');
                    break;
                case 'payment':
                    iconClass = 'fa-credit-card';
                    $item.find('.notification-title').prepend('<i class="fas ' + iconClass + ' text-success mr-1"></i> ');
                    break;
                case 'review':
                    iconClass = 'fa-star';
                    $item.find('.notification-title').prepend('<i class="fas ' + iconClass + ' text-warning mr-1"></i> ');
                    break;
                case 'system':
                    iconClass = 'fa-cog';
                    $item.find('.notification-title').prepend('<i class="fas ' + iconClass + ' text-info mr-1"></i> ');
                    break;
                default:
                    $item.find('.notification-title').prepend('<i class="fas ' + iconClass + ' text-secondary mr-1"></i> ');
            }
            
            // Set click handlers
            $item.find('.mark-read').on('click', function(e) {
                e.preventDefault();
                e.stopPropagation();
                const notificationId = $(this).data('id') || notification.notification_id;
                markAsRead(notificationId, $(this).closest('tr'));
            });
            
            $item.find('.delete-notification').on('click', function(e) {
                e.stopPropagation();
                const notificationId = $(this).data('id') || notification.notification_id;
                deleteNotification(notificationId, $(this).closest('tr'));
            });
            
            // Make entire row clickable
            $item.on('click', function() {
                // If you want to make the row clickable to view the notification
                // window.location.href = `notification.php?id=${notification.notification_id}`;
            });
            
            $notificationsList.append($item);
        });
    }
    
    // Update pagination
    function updatePagination(pagination) {
        const $pagination = $('#pagination');
        $pagination.empty();
        
        if (pagination.pages <= 1) return;
        
        let paginationHtml = '<ul class="pagination m-0">';
        
        // Previous button
        if (pagination.page > 1) {
            paginationHtml += `
                <li class="page-item">
                    <a class="page-link" href="#" data-page="${pagination.page - 1}">«</a>
                </li>
            `;
        } else {
            paginationHtml += `
                <li class="page-item disabled">
                    <span class="page-link">«</span>
                </li>
            `;
        }
        
        // Page numbers
        const maxPagesToShow = 5;
        let startPage = Math.max(1, pagination.page - Math.floor(maxPagesToShow / 2));
        let endPage = Math.min(pagination.pages, startPage + maxPagesToShow - 1);
        
        if (endPage - startPage + 1 < maxPagesToShow) {
            startPage = Math.max(1, endPage - maxPagesToShow + 1);
        }
        
        if (startPage > 1) {
            paginationHtml += `
                <li class="page-item">
                    <a class="page-link" href="#" data-page="1">1</a>
                </li>
            `;
            if (startPage > 2) {
                paginationHtml += `
                    <li class="page-item disabled">
                        <span class="page-link">...</span>
                    </li>
                `;
            }
        }
        
        for (let i = startPage; i <= endPage; i++) {
            if (i === pagination.page) {
                paginationHtml += `
                    <li class="page-item active">
                        <span class="page-link">${i}</span>
                    </li>
                `;
            } else {
                paginationHtml += `
                    <li class="page-item">
                        <a class="page-link" href="#" data-page="${i}">${i}</a>
                    </li>
                `;
            }
        }
        
        if (endPage < pagination.pages) {
            if (endPage < pagination.pages - 1) {
                paginationHtml += `
                    <li class="page-item disabled">
                        <span class="page-link">...</span>
                    </li>
                `;
            }
            paginationHtml += `
                <li class="page-item">
                    <a class="page-link" href="#" data-page="${pagination.pages}">${pagination.pages}</a>
                </li>
            `;
        }
        
        // Next button
        if (pagination.page < pagination.pages) {
            paginationHtml += `
                <li class="page-item">
                    <a class="page-link" href="#" data-page="${pagination.page + 1}">»</a>
                </li>
            `;
        } else {
            paginationHtml += `
                <li class="page-item disabled">
                    <span class="page-link">»</span>
                </li>
            `;
        }
        
        paginationHtml += '</ul>';
        $pagination.html(paginationHtml);
        
        // Add click handlers to pagination links
        $pagination.on('click', '.page-link:not(.disabled)', function(e) {
            e.preventDefault();
            const page = $(this).data('page');
            if (page) {
                currentPage = page;
                loadNotifications();
                // Scroll to top
                $('html, body').animate({ scrollTop: 0 }, 'fast');
            }
        });
    }
    
    // Update notification counts
    function updateNotificationCounts(pagination) {
        // Update the count badges in the sidebar
        // This is a simplified example - in a real app, you'd get these counts from the server
        // For now, we'll just show the total count
        $('#all-count').text(pagination.total);
        
        // You would typically make an AJAX call to get the unread count
        // For now, we'll just show a subset
        const unreadCount = Math.floor(Math.random() * 10); // Mock data
        $('#unread-count').text(unreadCount);
    }
    
    // Mark notification as read
    function markAsRead(notificationId, $row) {
        $.post('ajax/notifications.php', { 
            action: 'mark_read',
            id: notificationId
        }, function(response) {
            if (response.success) {
                $row.removeClass('unread font-weight-bold');
                $row.addClass('read');
                $row.find('.mark-read i.fa-star').addClass('d-none');
                $row.find('.mark-read i.fa-check-circle').addClass('d-none');
                
                // Update unread count
                const unreadCount = parseInt($('#unread-count').text()) - 1;
                if (unreadCount >= 0) {
                    $('#unread-count').text(unreadCount);
                }
            } else {
                showAlert('danger', response.message || 'Failed to mark as read');
            }
        }).fail(function() {
            showAlert('danger', 'Failed to update notification');
        });
    }
    
    // Delete notification
    function deleteNotification(notificationId, $row) {
        if (!confirm('Are you sure you want to delete this notification?')) {
            return;
        }
        
        $.post('ajax/notifications.php', { 
            action: 'delete',
            id: notificationId
        }, function(response) {
            if (response.success) {
                $row.fadeOut(300, function() {
                    $(this).remove();
                    // Check if there are no more notifications
                    if ($('#notificationsList tr').length === 0) {
                        $('#notificationsList').html(`
                            <tr>
                                <td class="text-center py-5">
                                    <i class="far fa-bell-slash fa-3x text-muted mb-3"></i>
                                    <p>No notifications found</p>
                                </td>
                            </tr>
                        `);
                    }
                });
                
                // Update counts
                const totalCount = parseInt($('#all-count').text()) - 1;
                $('#all-count').text(totalCount >= 0 ? totalCount : 0);
                
                if ($row.hasClass('unread')) {
                    const unreadCount = parseInt($('#unread-count').text()) - 1;
                    $('#unread-count').text(unreadCount >= 0 ? unreadCount : 0);
                }
                
                showAlert('success', 'Notification deleted');
            } else {
                showAlert('danger', response.message || 'Failed to delete notification');
            }
        }).fail(function() {
            showAlert('danger', 'Failed to delete notification');
        });
    }
    
    // Show alert message
    function showAlert(type, message) {
        const $alert = $(`
            <div class="alert alert-${type} alert-dismissible fade show" role="alert">
                ${message}
                <button type="button" class="close" data-dismiss="alert" aria-label="Close">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
        `);
        
        // Add to the top of the content
        $('.content-header').after($alert);
        
        // Auto-dismiss after 5 seconds
        setTimeout(() => {
            $alert.alert('close');
        }, 5000);
    }
    
    // Initialize tooltips
    $('[data-toggle="tooltip"]').tooltip();
});
</script>

<style>
/* =============================================
   LUXURY NOTIFICATIONS STYLES
   ============================================= */

/* Card Styles */
.executive-card {
    border: none;
    border-radius: 8px;
    box-shadow: 0 0 15px rgba(0, 0, 0, 0.05);
    margin-bottom: 1.5rem;
    transition: all 0.3s ease;
}

.executive-card:hover {
    box-shadow: 0 5px 20px rgba(0, 0, 0, 0.1);
}

/* Header Styles */
.page-header {
    padding: 1.5rem 1.5rem 0;
    margin-bottom: 1.5rem;
}

.page-title h1 {
    font-size: 1.75rem;
    font-weight: 600;
    color: #2c3e50;
    margin: 0;
}

.page-title h1 i {
    color: var(--luxury-gold);
    margin-right: 10px;
}

/* Navigation Pills */
.nav-luxury .nav-link {
    color: #6c757d;
    padding: 0.75rem 1.5rem;
    border-radius: 0;
    transition: all 0.2s;
    position: relative;
    overflow: hidden;
}

.nav-luxury .nav-link::before {
    content: '';
    position: absolute;
    left: 0;
    top: 0;
    height: 100%;
    width: 3px;
    background-color: transparent;
    transition: all 0.3s;
}

.nav-luxury .nav-link:hover,
.nav-luxury .nav-link.active {
    background-color: rgba(189, 148, 62, 0.1);
    color: var(--luxury-gold);
}

.nav-luxury .nav-link.active::before {
    background-color: var(--luxury-gold);
}

/* Notification Item */
.notification-item {
    transition: all 0.2s;
    border-left: 3px solid transparent;
}

.notification-item:hover {
    background-color: #f8f9fa;
}

.notification-item.unread {
    background-color: #f8f9fa;
    border-left-color: var(--luxury-gold);
}

.notification-icon {
    width: 40px;
    height: 40px;
    border-radius: 50%;
    background-color: rgba(189, 148, 62, 0.1);
    display: flex;
    align-items: center;
    justify-content: center;
    color: var(--luxury-gold);
    font-size: 1rem;
}

.notification-title {
    font-size: 0.95rem;
    margin-bottom: 0.25rem;
}

.notification-message {
    font-size: 0.85rem;
    line-height: 1.4;
}

.notification-time {
    font-size: 0.75rem;
}

/* Badges */
.badge {
    font-weight: 500;
    padding: 0.35em 0.65em;
    font-size: 0.7em;
}

/* Buttons */
.btn-luxury-gold {
    background-color: var(--luxury-gold);
    color: #fff;
    border: 1px solid var(--luxury-gold);
    transition: all 0.3s;
}

.btn-luxury-gold:hover {
    background-color: #d4af37;
    border-color: #d4af37;
    color: #fff;
    transform: translateY(-1px);
    box-shadow: 0 4px 8px rgba(0, 0, 0, 0.1);
}

/* Table Styles */
.table-luxury {
    border-collapse: separate;
    border-spacing: 0;
}

.table-luxury > thead > tr > th {
    border-bottom: 1px solid #e9ecef;
    font-weight: 600;
    text-transform: uppercase;
    font-size: 0.7rem;
    letter-spacing: 0.5px;
    color: #6c757d;
    padding: 1rem 1.5rem;
}

.table-luxury > tbody > tr > td {
    padding: 1.25rem 1.5rem;
    vertical-align: middle;
    border-top: 1px solid #f0f0f0;
}

/* Pagination */
.pagination .page-link {
    color: var(--luxury-gold);
    border: 1px solid #e9ecef;
    margin: 0 3px;
    border-radius: 4px !important;
}

.pagination .page-item.active .page-link {
    background-color: var(--luxury-gold);
    border-color: var(--luxury-gold);
}

/* Empty State */
.empty-state {
    padding: 3rem 1.5rem;
    text-align: center;
}

.empty-state i {
    font-size: 3.5rem;
    color: #e9ecef;
    margin-bottom: 1rem;
}

/* Responsive Adjustments */
@media (max-width: 768px) {
    .page-header {
        flex-direction: column;
        align-items: flex-start;
    }
    
    .page-actions {
        margin-top: 1rem;
        width: 100%;
    }
    
    .page-actions .btn {
        width: 100%;
        margin-bottom: 0.5rem;
    }
}
.notification-item {
    cursor: pointer;
    transition: background-color 0.2s;
}

.notification-item:hover {
    background-color: rgba(0, 0, 0, 0.03);
}

.notification-item.read {
    background-color: #f8f9fa;
}

.notification-item.read .notification-title,
.notification-item.read .notification-message {
    color: #6c757d;
    font-weight: normal;
}

.notification-item .mailbox-star {
    width: 20px;
    padding: 15px 10px;
    vertical-align: top;
}

.notification-item .mailbox-subject {
    padding: 10px;
}

.notification-item .mailbox-date {
    width: 100px;
    text-align: right;
    padding: 10px;
    white-space: nowrap;
}

.notification-item .time-ago {
    font-size: 0.8em;
    color: #6c757d;
    display: block;
    margin-top: 3px;
}

.notification-item .btn-group {
    opacity: 0;
    transition: opacity 0.2s;
}

.notification-item:hover .btn-group {
    opacity: 1;
}

/* Responsive styles */
@media (max-width: 767.98px) {
    .notification-item .mailbox-date {
        width: auto;
        text-align: left;
        padding-top: 0;
    }
    
    .notification-item .btn-group {
        opacity: 1;
        margin-top: 5px;
    }
    
    .notification-item .time-ago {
        display: inline-block;
        margin-right: 10px;
        margin-top: 0;
    }
}

/* Custom scrollbar for notification list */
.notification-list {
    max-height: 70vh;
    overflow-y: auto;
}

.notification-list::-webkit-scrollbar {
    width: 6px;
}

.notification-list::-webkit-scrollbar-track {
    background: #f1f1f1;
    border-radius: 10px;
}

.notification-list::-webkit-scrollbar-thumb {
    background: #888;
    border-radius: 10px;
}

.notification-list::-webkit-scrollbar-thumb:hover {
    background: #555;
}

/* Animation for new notifications */
@keyframes highlightNotification {
    0% { background-color: rgba(13, 110, 253, 0.1); }
    100% { background-color: transparent; }
}

.notification-item.highlight {
    animation: highlightNotification 2s ease-out;
}
</style>