<?php
/**
 * ============================================================================
 * HOTEL RESERVATION SYSTEM - NAVBAR INCLUDE
 * ============================================================================
 * Version: 1.0
 * Date: 2019-07-26
 * Description: Dynamic navigation bar based on user role
 * ============================================================================
 */

// Check if user is logged in
$is_logged_in = isset($_SESSION['user_id']) && !empty($_SESSION['user_id']);
$user_role = $is_logged_in ? $_SESSION['role'] ?? '' : '';
$user_name = $is_logged_in ? ($_SESSION['first_name'] ?? '') . ' ' . ($_SESSION['last_name'] ?? '') : '';
$user_email = $is_logged_in ? $_SESSION['email'] ?? '' : '';

// Get current page for active navigation
$current_page = basename($_SERVER['PHP_SELF'], '.php');
$current_dir = basename(dirname($_SERVER['PHP_SELF']));

// Function to check if nav item is active
function isActive($page, $directory = '') {
    global $current_page, $current_dir;
    
    if (!empty($directory)) {
        return $current_dir === $directory && $current_page === $page;
    }
    return $current_page === $page;
}

// Function to get nav link based on role
function getNavLink($page, $role = '') {
    $base_paths = [
        'admin' => '../admin/',
        'receptionist' => '../receptionist/',
        'guest' => '../guest/'
    ];
    
    if (!empty($role) && isset($base_paths[$role])) {
        return $base_paths[$role] . $page . '.php';
    }
    
    return $page . '.php';
}
?>

<!-- Navigation Bar -->
<nav class="navbar navbar-expand-lg navbar-dark bg-primary sticky-top shadow-sm">
    <div class="container-fluid">
        <!-- Brand -->
        <a class="navbar-brand d-flex align-items-center" href="<?php echo $is_logged_in ? getNavLink('dashboard', $user_role) : '../index.php'; ?>">
            <i class="fas fa-hotel me-2"></i>
            <span class="fw-bold"><?php echo defined('APP_NAME') ? APP_NAME : 'Hotel System'; ?></span>
        </a>

        <!-- Mobile Toggle Button -->
        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav" 
                aria-controls="navbarNav" aria-expanded="false" aria-label="Toggle navigation">
            <span class="navbar-toggler-icon"></span>
        </button>

        <!-- Navigation Menu -->
        <div class="collapse navbar-collapse" id="navbarNav">
            <?php if ($is_logged_in): ?>
                <!-- Left Side Navigation -->
                <ul class="navbar-nav me-auto">
                    <?php if ($user_role === 'admin'): ?>
                        <!-- Admin Navigation -->
                        <li class="nav-item">
                            <a class="nav-link <?php echo isActive('dashboard', 'admin') ? 'active' : ''; ?>" 
                               href="<?php echo getNavLink('dashboard', 'admin'); ?>">
                                <i class="fas fa-tachometer-alt me-1"></i>
                                Dashboard
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link <?php echo isActive('rooms', 'admin') ? 'active' : ''; ?>" 
                               href="<?php echo getNavLink('rooms', 'admin'); ?>">
                                <i class="fas fa-bed me-1"></i>
                                Kamar
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link <?php echo isActive('bookings', 'admin') ? 'active' : ''; ?>" 
                               href="<?php echo getNavLink('bookings', 'admin'); ?>">
                                <i class="fas fa-calendar-check me-1"></i>
                                Booking
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link <?php echo isActive('users', 'admin') ? 'active' : ''; ?>" 
                               href="<?php echo getNavLink('users', 'admin'); ?>">
                                <i class="fas fa-users me-1"></i>
                                Users
                            </a>
                        </li>
                        <li class="nav-item dropdown">
                            <a class="nav-link dropdown-toggle" href="#" id="adminDropdown" role="button" 
                               data-bs-toggle="dropdown" aria-expanded="false">
                                <i class="fas fa-cogs me-1"></i>
                                Manajemen
                            </a>
                            <ul class="dropdown-menu">
                                <li><a class="dropdown-item" href="#">
                                    <i class="fas fa-chart-bar me-2"></i>Laporan
                                </a></li>
                                <li><a class="dropdown-item" href="#">
                                    <i class="fas fa-cog me-2"></i>Pengaturan
                                </a></li>
                                <li><hr class="dropdown-divider"></li>
                                <li><a class="dropdown-item" href="#">
                                    <i class="fas fa-database me-2"></i>Backup Data
                                </a></li>
                            </ul>
                        </li>

                    <?php elseif ($user_role === 'receptionist'): ?>
                        <!-- Receptionist Navigation -->
                        <li class="nav-item">
                            <a class="nav-link <?php echo isActive('dashboard', 'receptionist') ? 'active' : ''; ?>" 
                               href="<?php echo getNavLink('dashboard', 'receptionist'); ?>">
                                <i class="fas fa-tachometer-alt me-1"></i>
                                Dashboard
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link <?php echo isActive('checkin', 'receptionist') ? 'active' : ''; ?>" 
                               href="<?php echo getNavLink('checkin', 'receptionist'); ?>">
                                <i class="fas fa-sign-in-alt me-1"></i>
                                Check-in
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link <?php echo isActive('checkout', 'receptionist') ? 'active' : ''; ?>" 
                               href="<?php echo getNavLink('checkout', 'receptionist'); ?>">
                                <i class="fas fa-sign-out-alt me-1"></i>
                                Check-out
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link <?php echo isActive('availability', 'receptionist') ? 'active' : ''; ?>" 
                               href="<?php echo getNavLink('availability', 'receptionist'); ?>">
                                <i class="fas fa-calendar-alt me-1"></i>
                                Ketersediaan
                            </a>
                        </li>
                        <li class="nav-item dropdown">
                            <a class="nav-link dropdown-toggle" href="#" id="receptionistDropdown" role="button" 
                               data-bs-toggle="dropdown" aria-expanded="false">
                                <i class="fas fa-concierge-bell me-1"></i>
                                Layanan
                            </a>
                            <ul class="dropdown-menu">
                                <li><a class="dropdown-item" href="#">
                                    <i class="fas fa-search me-2"></i>Cari Booking
                                </a></li>
                                <li><a class="dropdown-item" href="#">
                                    <i class="fas fa-bed me-2"></i>Status Kamar
                                </a></li>
                                <li><hr class="dropdown-divider"></li>
                                <li><a class="dropdown-item" href="#">
                                    <i class="fas fa-phone me-2"></i>Kontak Tamu
                                </a></li>
                            </ul>
                        </li>

                    <?php elseif ($user_role === 'guest'): ?>
                        <!-- Guest Navigation -->
                        <li class="nav-item">
                            <a class="nav-link <?php echo isActive('dashboard', 'guest') ? 'active' : ''; ?>" 
                               href="<?php echo getNavLink('dashboard', 'guest'); ?>">
                                <i class="fas fa-tachometer-alt me-1"></i>
                                Dashboard
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link <?php echo isActive('booking', 'guest') ? 'active' : ''; ?>" 
                               href="<?php echo getNavLink('booking', 'guest'); ?>">
                                <i class="fas fa-plus-circle me-1"></i>
                                Booking Baru
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link <?php echo isActive('mybookings', 'guest') ? 'active' : ''; ?>" 
                               href="<?php echo getNavLink('mybookings', 'guest'); ?>">
                                <i class="fas fa-calendar-check me-1"></i>
                                Booking Saya
                            </a>
                        </li>
                        <li class="nav-item dropdown">
                            <a class="nav-link dropdown-toggle" href="#" id="guestDropdown" role="button" 
                               data-bs-toggle="dropdown" aria-expanded="false">
                                <i class="fas fa-user-circle me-1"></i>
                                Akun
                            </a>
                            <ul class="dropdown-menu">
                                <li><a class="dropdown-item" href="#">
                                    <i class="fas fa-user-edit me-2"></i>Edit Profil
                                </a></li>
                                <li><a class="dropdown-item" href="#">
                                    <i class="fas fa-history me-2"></i>Riwayat
                                </a></li>
                                <li><hr class="dropdown-divider"></li>
                                <li><a class="dropdown-item" href="#">
                                    <i class="fas fa-star me-2"></i>Review
                                </a></li>
                            </ul>
                        </li>
                    <?php endif; ?>
                </ul>

                <!-- Right Side Navigation -->
                <ul class="navbar-nav ms-auto">
                    <!-- Notifications -->
                    <li class="nav-item dropdown">
                        <a class="nav-link dropdown-toggle position-relative" href="#" id="notificationDropdown" 
                           role="button" data-bs-toggle="dropdown" aria-expanded="false">
                            <i class="fas fa-bell"></i>
                            <span class="position-absolute top-0 start-100 translate-middle badge rounded-pill bg-danger notification-badge" 
                                  style="font-size: 0.6rem;">
                                3
                                <span class="visually-hidden">unread notifications</span>
                            </span>
                        </a>
                        <ul class="dropdown-menu dropdown-menu-end notification-dropdown">
                            <li><h6 class="dropdown-header">
                                <i class="fas fa-bell me-2"></i>Notifikasi
                            </h6></li>
                            <li><hr class="dropdown-divider"></li>
                            <li><a class="dropdown-item" href="#">
                                <div class="d-flex">
                                    <div class="flex-shrink-0">
                                        <i class="fas fa-info-circle text-primary"></i>
                                    </div>
                                    <div class="flex-grow-1 ms-2">
                                        <small class="text-muted">2 menit lalu</small>
                                        <p class="mb-0 small">Booking baru masuk</p>
                                    </div>
                                </div>
                            </a></li>
                            <li><a class="dropdown-item" href="#">
                                <div class="d-flex">
                                    <div class="flex-shrink-0">
                                        <i class="fas fa-check-circle text-success"></i>
                                    </div>
                                    <div class="flex-grow-1 ms-2">
                                        <small class="text-muted">1 jam lalu</small>
                                        <p class="mb-0 small">Check-in berhasil</p>
                                    </div>
                                </div>
                            </a></li>
                            <li><hr class="dropdown-divider"></li>
                            <li><a class="dropdown-item text-center" href="#">
                                <small>Lihat semua notifikasi</small>
                            </a></li>
                        </ul>
                    </li>

                    <!-- User Menu -->
                    <li class="nav-item dropdown">
                        <a class="nav-link dropdown-toggle d-flex align-items-center" href="#" id="userDropdown" 
                           role="button" data-bs-toggle="dropdown" aria-expanded="false">
                            <div class="user-avatar me-2">
                                <?php echo strtoupper(substr($user_name, 0, 1)); ?>
                            </div>
                            <div class="user-info d-none d-md-block">
                                <div class="user-name"><?php echo htmlspecialchars(trim($user_name)); ?></div>
                                <small class="user-role text-light"><?php echo ucfirst($user_role); ?></small>
                            </div>
                        </a>
                        <ul class="dropdown-menu dropdown-menu-end user-dropdown">
                            <li><h6 class="dropdown-header">
                                <div class="text-center">
                                    <div class="user-avatar-large mb-2">
                                        <?php echo strtoupper(substr($user_name, 0, 1)); ?>
                                    </div>
                                    <strong><?php echo htmlspecialchars(trim($user_name)); ?></strong><br>
                                    <small class="text-muted"><?php echo htmlspecialchars($user_email); ?></small><br>
                                    <span class="badge bg-primary"><?php echo ucfirst($user_role); ?></span>
                                </div>
                            </h6></li>
                            <li><hr class="dropdown-divider"></li>
                            <li><a class="dropdown-item" href="#">
                                <i class="fas fa-user me-2"></i>Profil Saya
                            </a></li>
                            <li><a class="dropdown-item" href="#">
                                <i class="fas fa-cog me-2"></i>Pengaturan
                            </a></li>
                            <?php if ($user_role === 'guest'): ?>
                            <li><a class="dropdown-item" href="#">
                                <i class="fas fa-heart me-2"></i>Favorit
                            </a></li>
                            <?php endif; ?>
                            <li><hr class="dropdown-divider"></li>
                            <li><a class="dropdown-item" href="#">
                                <i class="fas fa-question-circle me-2"></i>Bantuan
                            </a></li>
                            <li><a class="dropdown-item text-danger" href="../logout.php">
                                <i class="fas fa-sign-out-alt me-2"></i>Logout
                            </a></li>
                        </ul>
                    </li>
                </ul>

            <?php else: ?>
                <!-- Not Logged In Navigation -->
                <ul class="navbar-nav ms-auto">
                    <li class="nav-item">
                        <a class="nav-link" href="../index.php">
                            <i class="fas fa-home me-1"></i>
                            Beranda
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="../login.php">
                            <i class="fas fa-sign-in-alt me-1"></i>
                            Login
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="../register.php">
                            <i class="fas fa-user-plus me-1"></i>
                            Register
                        </a>
                    </li>
                </ul>
            <?php endif; ?>
        </div>
    </div>
</nav>

<!-- Quick Search Bar (for logged in users) -->
<?php if ($is_logged_in && ($user_role === 'admin' || $user_role === 'receptionist')): ?>
<div class="quick-search-bar bg-light border-bottom py-2">
    <div class="container-fluid">
        <form class="d-flex" role="search">
            <div class="input-group input-group-sm">
                <span class="input-group-text">
                    <i class="fas fa-search"></i>
                </span>
                <input class="form-control" type="search" placeholder="Cari booking, kamar, atau tamu..." 
                       aria-label="Search" id="quickSearch">
                <button class="btn btn-outline-primary" type="submit">
                    <i class="fas fa-search me-1"></i>Cari
                </button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>

<!-- Navbar Styles -->
<style>
    .navbar {
        box-shadow: 0 2px 4px rgba(0,0,0,0.1);
        z-index: 1030;
    }
    
    .navbar-brand {
        font-size: 1.25rem;
        font-weight: 600;
    }
    
    .nav-link {
        transition: all 0.3s ease;
        border-radius: 5px;
        margin: 0 2px;
    }
    
    .nav-link:hover {
        background-color: rgba(255, 255, 255, 0.1);
        transform: translateY(-1px);
    }
    
    .nav-link.active {
        background-color: rgba(255, 255, 255, 0.2);
        font-weight: 600;
    }
    
    .user-avatar {
        width: 32px;
        height: 32px;
        background: linear-gradient(135deg, #28a745 0%, #20c997 100%);
        border-radius: 50%;
        display: flex;
        align-items: center;
        justify-content: center;
        color: white;
        font-weight: bold;
        font-size: 0.875rem;
    }
    
    .user-avatar-large {
        width: 50px;
        height: 50px;
        background: linear-gradient(135deg, #28a745 0%, #20c997 100%);
        border-radius: 50%;
        display: flex;
        align-items: center;
        justify-content: center;
        color: white;
        font-weight: bold;
        font-size: 1.25rem;
        margin: 0 auto;
    }
    
    .user-name {
        font-size: 0.875rem;
        font-weight: 500;
        line-height: 1.2;
    }
    
    .user-role {
        font-size: 0.75rem;
        opacity: 0.8;
    }
    
    .user-dropdown {
        min-width: 250px;
    }
    
    .notification-dropdown {
        min-width: 300px;
        max-height: 400px;
        overflow-y: auto;
    }
    
    .notification-badge {
        font-size: 0.6rem !important;
        padding: 0.25em 0.4em;
    }
    
    .dropdown-item {
        transition: all 0.3s ease;
    }
    
    .dropdown-item:hover {
        background-color: #f8f9fa;
        transform: translateX(3px);
    }
    
    .quick-search-bar {
        box-shadow: 0 1px 3px rgba(0,0,0,0.1);
    }
    
    .quick-search-bar .input-group {
        max-width: 400px;
        margin: 0 auto;
    }
    
    /* Mobile responsiveness */
    @media (max-width: 991.98px) {
        .navbar-nav {
            padding-top: 1rem;
        }
        
        .nav-link {
            padding: 0.75rem 1rem;
        }
        
        .user-info {
            display: block !important;
        }
        
        .quick-search-bar {
            padding: 1rem;
        }
        
        .quick-search-bar .input-group {
            max-width: none;
        }
    }
    
    /* Animation for navbar collapse */
    .navbar-collapse {
        transition: all 0.3s ease;
    }
    
    /* Active state animations */
    @keyframes pulse {
        0% { transform: scale(1); }
        50% { transform: scale(1.05); }
        100% { transform: scale(1); }
    }
    
    .notification-badge {
        animation: pulse 2s infinite;
    }
    
    /* High contrast mode */
    @media (prefers-contrast: high) {
        .navbar {
            border-bottom: 2px solid #fff;
        }
        
        .nav-link.active {
            border: 2px solid #fff;
        }
    }
    
    /* Reduced motion */
    @media (prefers-reduced-motion: reduce) {
        .nav-link,
        .dropdown-item,
        .notification-badge {
            transition: none;
            animation: none;
        }
    }
</style>

<!-- Navbar JavaScript -->
<script>
    document.addEventListener('DOMContentLoaded', function() {
        // Auto-close navbar on mobile when clicking outside
        document.addEventListener('click', function(event) {
            const navbar = document.querySelector('.navbar-collapse');
            const toggler = document.querySelector('.navbar-toggler');
            
            if (navbar && navbar.classList.contains('show')) {
                if (!navbar.contains(event.target) && !toggler.contains(event.target)) {
                    const collapse = new bootstrap.Collapse(navbar, {
                        toggle: false
                    });
                    collapse.hide();
                }
            }
        });
        
        // Quick search functionality
        const quickSearch = document.getElementById('quickSearch');
        if (quickSearch) {
            quickSearch.addEventListener('keypress', function(e) {
                if (e.key === 'Enter') {
                    e.preventDefault();
                    // Implement search functionality here
                    console.log('Searching for:', this.value);
                }
            });
        }
        
        // Mark notifications as read when dropdown is opened
        const notificationDropdown = document.getElementById('notificationDropdown');
        if (notificationDropdown) {
            notificationDropdown.addEventListener('shown.bs.dropdown', function() {
                // Implement mark as read functionality
                setTimeout(() => {
                    const badge = this.querySelector('.notification-badge');
                    if (badge) {
                        badge.style.opacity = '0.5';
                    }
                }, 1000);
            });
        }
    });
</script>
