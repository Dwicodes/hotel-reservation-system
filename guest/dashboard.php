<?php
/**
 * ============================================================================
 * HOTEL RESERVATION SYSTEM - GUEST DASHBOARD
 * ============================================================================
 * Version: 1.0
 * Date: 2019-07-26
 * Description: Main dashboard for guest users
 * ============================================================================
 */

// Include configuration
require_once '../config.php';

// Check if user is logged in and has guest role
require_auth('guest');

// Initialize variables
$error_message = '';
$success_message = '';

/**
 * Get guest profile information
 */
function getGuestProfile($user_id) {
    global $conn;
    
    $stmt = $conn->prepare("
        SELECT user_id, first_name, last_name, email, phone, 
               email_verified, created_at, last_login
        FROM users 
        WHERE user_id = ? AND role = 'guest'
    ");
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $profile = $result->fetch_assoc();
    $stmt->close();
    
    return $profile;
}

/**
 * Get guest's booking statistics
 */
function getBookingStatistics($user_id) {
    global $conn;
    
    $stats = [];
    
    // Total bookings
    $stmt = $conn->prepare("SELECT COUNT(*) as total FROM bookings WHERE user_id = ?");
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $stats['total'] = $result->fetch_assoc()['total'];
    $stmt->close();
    
    // Active bookings (confirmed, checked-in)
    $stmt = $conn->prepare("
        SELECT COUNT(*) as active 
        FROM bookings 
        WHERE user_id = ? AND booking_status IN ('confirmed', 'checked-in')
    ");
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $stats['active'] = $result->fetch_assoc()['active'];
    $stmt->close();
    
    // Completed bookings
    $stmt = $conn->prepare("
        SELECT COUNT(*) as completed 
        FROM bookings 
        WHERE user_id = ? AND booking_status = 'completed'
    ");
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $stats['completed'] = $result->fetch_assoc()['completed'];
    $stmt->close();
    
    // Pending bookings
    $stmt = $conn->prepare("
        SELECT COUNT(*) as pending 
        FROM bookings 
        WHERE user_id = ? AND booking_status = 'pending'
    ");
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $stats['pending'] = $result->fetch_assoc()['pending'];
    $stmt->close();
    
    return $stats;
}

/**
 * Get guest's active bookings
 */
function getActiveBookings($user_id) {
    global $conn;
    
    $stmt = $conn->prepare("
        SELECT b.*, r.room_number, rt.type_name, rt.base_price
        FROM bookings b
        JOIN rooms r ON b.room_id = r.room_id
        JOIN room_types rt ON r.type_id = rt.type_id
        WHERE b.user_id = ? 
        AND b.booking_status IN ('pending', 'confirmed', 'checked-in')
        ORDER BY b.check_in_date ASC
    ");
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $bookings = $result->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    
    return $bookings;
}

/**
 * Get guest's recent bookings (completed)
 */
function getRecentBookings($user_id, $limit = 5) {
    global $conn;
    
    $stmt = $conn->prepare("
        SELECT b.*, r.room_number, rt.type_name, rt.base_price
        FROM bookings b
        JOIN rooms r ON b.room_id = r.room_id
        JOIN room_types rt ON r.type_id = rt.type_id
        WHERE b.user_id = ? 
        AND b.booking_status IN ('completed', 'cancelled')
        ORDER BY b.created_at DESC
        LIMIT ?
    ");
    $stmt->bind_param("ii", $user_id, $limit);
    $stmt->execute();
    $result = $stmt->get_result();
    $bookings = $result->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    
    return $bookings;
}

/**
 * Get upcoming events for guest
 */
function getUpcomingEvents($user_id) {
    global $conn;
    
    $stmt = $conn->prepare("
        SELECT b.booking_reference, b.check_in_date, b.check_out_date, 
               b.booking_status, r.room_number, rt.type_name
        FROM bookings b
        JOIN rooms r ON b.room_id = r.room_id
        JOIN room_types rt ON r.type_id = rt.type_id
        WHERE b.user_id = ? 
        AND b.booking_status IN ('confirmed', 'checked-in')
        AND (
            DATE(b.check_in_date) BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 30 DAY)
            OR DATE(b.check_out_date) BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 30 DAY)
        )
        ORDER BY b.check_in_date ASC
    ");
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $events = $result->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    
    return $events;
}

/**
 * Calculate total amount spent
 */
function getTotalSpent($user_id) {
    global $conn;
    
    $stmt = $conn->prepare("
        SELECT COALESCE(SUM(total_amount), 0) as total_spent 
        FROM bookings 
        WHERE user_id = ? AND booking_status = 'completed' AND total_amount IS NOT NULL
    ");
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $data = $result->fetch_assoc();
    $stmt->close();
    
    return $data['total_spent'];
}

// Get user ID from session
$user_id = $_SESSION['user_id'];

// Get data for dashboard
$guest_profile = getGuestProfile($user_id);
$booking_stats = getBookingStatistics($user_id);
$active_bookings = getActiveBookings($user_id);
$recent_bookings = getRecentBookings($user_id);
$upcoming_events = getUpcomingEvents($user_id);
$total_spent = getTotalSpent($user_id);

// Check if profile was found
if (!$guest_profile) {
    $error_message = 'Profile tamu tidak ditemukan.';
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard Tamu - <?php echo APP_NAME; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/aos@2.3.4/dist/aos.css" rel="stylesheet">
    <style>
        body {
            background-color: #f8f9fa;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }
        
        .sidebar {
            min-height: 100vh;
            background: linear-gradient(135deg, #007bff 0%, #6610f2 100%);
            box-shadow: 2px 0 10px rgba(0,0,0,0.1);
        }
        
        .sidebar .nav-link {
            color: rgba(255,255,255,0.8);
            padding: 12px 20px;
            margin: 5px 15px;
            border-radius: 10px;
            transition: all 0.3s ease;
        }
        
        .sidebar .nav-link:hover,
        .sidebar .nav-link.active {
            background: rgba(255,255,255,0.2);
            color: white;
            transform: translateX(5px);
        }
        
        .sidebar .nav-link i {
            width: 20px;
            text-align: center;
            margin-right: 10px;
        }
        
        .main-content {
            margin-left: 250px;
            padding: 20px;
        }
        
        .page-header {
            background: linear-gradient(135deg, #007bff 0%, #6610f2 100%);
            color: white;
            padding: 30px;
            border-radius: 15px;
            margin-bottom: 30px;
            box-shadow: 0 4px 6px rgba(0, 0, 0, 0.1);
        }
        
        .page-header h1 {
            margin: 0;
            font-weight: 700;
        }
        
        .page-header p {
            margin: 5px 0 0 0;
            opacity: 0.9;
        }
        
        .profile-card {
            background: white;
            border-radius: 15px;
            padding: 25px;
            box-shadow: 0 4px 15px rgba(0, 0, 0, 0.1);
            margin-bottom: 20px;
            border-left: 5px solid #007bff;
        }
        
        .stats-card {
            background: white;
            border-radius: 15px;
            padding: 25px;
            box-shadow: 0 4px 15px rgba(0, 0, 0, 0.1);
            margin-bottom: 20px;
            transition: all 0.3s ease;
            border-left: 5px solid;
        }
        
        .stats-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 8px 25px rgba(0, 0, 0, 0.15);
        }
        
        .stats-card.total {
            border-left-color: #007bff;
        }
        
        .stats-card.active {
            border-left-color: #28a745;
        }
        
        .stats-card.completed {
            border-left-color: #6c757d;
        }
        
        .stats-card.pending {
            border-left-color: #ffc107;
        }
        
        .stats-card .stats-icon {
            font-size: 2.5rem;
            margin-bottom: 15px;
        }
        
        .stats-card.total .stats-icon {
            color: #007bff;
        }
        
        .stats-card.active .stats-icon {
            color: #28a745;
        }
        
        .stats-card.completed .stats-icon {
            color: #6c757d;
        }
        
        .stats-card.pending .stats-icon {
            color: #ffc107;
        }
        
        .stats-number {
            font-size: 2.5rem;
            font-weight: 700;
            margin: 10px 0;
        }
        
        .stats-label {
            color: #6c757d;
            font-size: 0.9rem;
            font-weight: 500;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }
        
        .card {
            border: none;
            border-radius: 15px;
            box-shadow: 0 4px 15px rgba(0, 0, 0, 0.1);
            margin-bottom: 20px;
        }
        
        .card-header {
            background: linear-gradient(135deg, #007bff 0%, #6610f2 100%);
            color: white;
            border-radius: 15px 15px 0 0 !important;
            font-weight: 600;
            padding: 15px 20px;
        }
        
        .btn-primary {
            background: linear-gradient(135deg, #007bff 0%, #0056b3 100%);
            border: none;
            border-radius: 8px;
            font-weight: 600;
            transition: all 0.3s ease;
        }
        
        .btn-primary:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(0, 123, 255, 0.4);
        }
        
        .btn-success {
            background: linear-gradient(135deg, #28a745 0%, #20c997 100%);
            border: none;
            border-radius: 8px;
        }
        
        .btn-warning {
            background: linear-gradient(135deg, #ffc107 0%, #e0a800 100%);
            border: none;
            border-radius: 8px;
            color: #333;
        }
        
        .btn-info {
            background: linear-gradient(135deg, #17a2b8 0%, #138496 100%);
            border: none;
            border-radius: 8px;
        }
        
        .booking-card {
            background: white;
            border-radius: 15px;
            padding: 20px;
            margin-bottom: 15px;
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.1);
            transition: all 0.3s ease;
            border-left: 5px solid;
        }
        
        .booking-card.confirmed {
            border-left-color: #28a745;
        }
        
        .booking-card.pending {
            border-left-color: #ffc107;
        }
        
        .booking-card.checked-in {
            border-left-color: #007bff;
        }
        
        .booking-card:hover {
            transform: translateY(-3px);
            box-shadow: 0 6px 20px rgba(0, 0, 0, 0.15);
        }
        
        .status-badge {
            padding: 5px 12px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
            text-transform: uppercase;
        }
        
        .status-confirmed {
            background-color: #d4edda;
            color: #155724;
        }
        
        .status-pending {
            background-color: #fff3cd;
            color: #856404;
        }
        
        .status-checked-in {
            background-color: #cce5ff;
            color: #004085;
        }
        
        .status-completed {
            background-color: #e2e3e5;
            color: #383d41;
        }
        
        .status-cancelled {
            background-color: #f8d7da;
            color: #721c24;
        }
        
        .profile-info {
            display: flex;
            align-items: center;
            margin-bottom: 15px;
        }
        
        .profile-avatar {
            width: 80px;
            height: 80px;
            border-radius: 50%;
            background: linear-gradient(135deg, #007bff 0%, #6610f2 100%);
            display: flex;
            align-items: center;
            justify-content: center;
            margin-right: 20px;
            color: white;
            font-size: 2rem;
            font-weight: bold;
        }
        
        .info-item {
            margin-bottom: 8px;
        }
        
        .info-label {
            font-weight: 600;
            color: #495057;
            min-width: 120px;
            display: inline-block;
        }
        
        .info-value {
            color: #212529;
        }
        
        .table {
            background: white;
            border-radius: 10px;
            overflow: hidden;
        }
        
        .table thead th {
            background: linear-gradient(135deg, #007bff 0%, #6610f2 100%);
            color: white;
            border: none;
            font-weight: 600;
            padding: 15px;
        }
        
        .table tbody td {
            padding: 12px 15px;
            vertical-align: middle;
            border-color: #e9ecef;
        }
        
        .table tbody tr:hover {
            background-color: #f8f9fa;
        }
        
        .breadcrumb {
            background: none;
            padding: 0;
            margin-bottom: 20px;
        }
        
        .breadcrumb-item a {
            color: #007bff;
            text-decoration: none;
        }
        
        .breadcrumb-item.active {
            color: #6c757d;
        }
        
        .welcome-section {
            background: linear-gradient(135deg, #e3f2fd 0%, #f3e5f5 100%);
            border-radius: 15px;
            padding: 20px;
            margin-bottom: 20px;
            border-left: 5px solid #2196f3;
        }
        
        .quick-actions {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 15px;
            margin-bottom: 30px;
        }
        
        .quick-action-btn {
            background: white;
            border: 2px solid #e9ecef;
            border-radius: 15px;
            padding: 20px;
            text-align: center;
            transition: all 0.3s ease;
            text-decoration: none;
            color: #333;
        }
        
        .quick-action-btn:hover {
            border-color: #007bff;
            color: #007bff;
            transform: translateY(-3px);
            box-shadow: 0 6px 20px rgba(0, 123, 255, 0.2);
        }
        
        .quick-action-btn i {
            font-size: 2rem;
            margin-bottom: 10px;
            display: block;
        }
        
        @media (max-width: 768px) {
            .sidebar {
                transform: translateX(-100%);
                position: fixed;
                z-index: 1000;
                width: 250px;
            }
            
            .main-content {
                margin-left: 0;
            }
            
            .profile-info {
                flex-direction: column;
                text-align: center;
            }
            
            .profile-avatar {
                margin-right: 0;
                margin-bottom: 15px;
            }
        }
    </style>
</head>
<body>
    <!-- Sidebar -->
    <div class="sidebar position-fixed">
        <div class="d-flex flex-column">
            <div class="p-4 text-center border-bottom border-light border-opacity-25">
                <h4 class="text-white mb-0">
                    <i class="fas fa-user me-2"></i>
                    Panel Tamu
                </h4>
                <small class="text-white-50">Guest Dashboard</small>
            </div>
            
            <nav class="nav flex-column py-3">
                <a href="dashboard.php" class="nav-link active">
                    <i class="fas fa-tachometer-alt"></i>
                    Dashboard
                </a>
                <a href="booking.php" class="nav-link">
                    <i class="fas fa-plus-circle"></i>
                    Booking Baru
                </a>
                <a href="mybookings.php" class="nav-link">
                    <i class="fas fa-calendar-check"></i>
                    Booking Saya
                </a>
                <a href="#" class="nav-link">
                    <i class="fas fa-user-edit"></i>
                    Profil
                </a>
                <a href="#" class="nav-link">
                    <i class="fas fa-history"></i>
                    Riwayat
                </a>
                <a href="#" class="nav-link">
                    <i class="fas fa-cog"></i>
                    Pengaturan
                </a>
                
                <hr class="border-light border-opacity-25 mx-3">
                
                <a href="../logout.php" class="nav-link text-warning">
                    <i class="fas fa-sign-out-alt"></i>
                    Logout
                </a>
            </nav>
        </div>
    </div>

    <!-- Main Content -->
    <div class="main-content">
        <!-- Breadcrumb -->
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb">
                <li class="breadcrumb-item active">Dashboard</li>
            </ol>
        </nav>

        <!-- Page Header -->
        <div class="page-header" data-aos="fade-down">
            <div class="d-flex justify-content-between align-items-center">
                <div>
                    <h1><i class="fas fa-home me-3"></i>Selamat Datang</h1>
                    <p>Kelola booking dan nikmati pengalaman menginap yang menyenangkan</p>
                </div>
                <div>
                    <i class="fas fa-user-circle fa-3x opacity-50"></i>
                </div>
            </div>
        </div>

        <!-- Alert Messages -->
        <?php if (!empty($error_message)): ?>
            <div class="alert alert-danger alert-dismissible fade show" role="alert" data-aos="fade-in">
                <i class="fas fa-exclamation-triangle me-2"></i>
                <?php echo htmlspecialchars($error_message); ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>

        <?php if (!empty($success_message)): ?>
            <div class="alert alert-success alert-dismissible fade show" role="alert" data-aos="fade-in">
                <i class="fas fa-check-circle me-2"></i>
                <?php echo htmlspecialchars($success_message); ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>

        <div class="row">
            <div class="col-lg-4">
                <!-- Profile Card -->
                <?php if ($guest_profile): ?>
                <div class="profile-card" data-aos="fade-right">
                    <h5 class="mb-4">
                        <i class="fas fa-user me-2 text-primary"></i>
                        Profil Saya
                    </h5>
                    
                    <div class="profile-info">
                        <div class="profile-avatar">
                            <?php echo strtoupper(substr($guest_profile['first_name'], 0, 1) . substr($guest_profile['last_name'], 0, 1)); ?>
                        </div>
                        <div>
                            <h4 class="mb-1"><?php echo htmlspecialchars($guest_profile['first_name'] . ' ' . $guest_profile['last_name']); ?></h4>
                            <span class="badge bg-primary">Tamu</span>
                            <?php if ($guest_profile['email_verified']): ?>
                                <span class="badge bg-success">Email Terverifikasi</span>
                            <?php endif; ?>
                        </div>
                    </div>
                    
                    <div class="info-item">
                        <span class="info-label">Email:</span>
                        <span class="info-value"><?php echo htmlspecialchars($guest_profile['email']); ?></span>
                    </div>
                    
                    <div class="info-item">
                        <span class="info-label">Telepon:</span>
                        <span class="info-value"><?php echo htmlspecialchars($guest_profile['phone'] ?: 'Belum diisi'); ?></span>
                    </div>
                    
                    <div class="info-item">
                        <span class="info-label">Bergabung:</span>
                        <span class="info-value"><?php echo date('d F Y', strtotime($guest_profile['created_at'])); ?></span>
                    </div>
                    
                    <div class="info-item">
                        <span class="info-label">Login Terakhir:</span>
                        <span class="info-value">
                            <?php echo $guest_profile['last_login'] ? date('d/m/Y H:i', strtotime($guest_profile['last_login'])) : 'Belum pernah'; ?>
                        </span>
                    </div>
                    
                    <div class="mt-3">
                        <a href="#" class="btn btn-outline-primary btn-sm">
                            <i class="fas fa-edit me-1"></i>Edit Profil
                        </a>
                    </div>
                </div>
                <?php endif; ?>

                <!-- Quick Actions -->
                <div class="card" data-aos="fade-right" data-aos-delay="200">
                    <div class="card-header">
                        <h5 class="mb-0">
                            <i class="fas fa-bolt me-2"></i>Aksi Cepat
                        </h5>
                    </div>
                    <div class="card-body">
                        <div class="d-grid gap-2">
                            <a href="booking.php" class="btn btn-primary">
                                <i class="fas fa-plus-circle me-2"></i>Booking Baru
                            </a>
                            <a href="mybookings.php" class="btn btn-outline-primary">
                                <i class="fas fa-calendar-check me-2"></i>Lihat Booking Saya
                            </a>
                            <a href="#" class="btn btn-outline-info">
                                <i class="fas fa-bed me-2"></i>Cek Ketersediaan
                            </a>
                            <a href="#" class="btn btn-outline-success">
                                <i class="fas fa-phone me-2"></i>Hubungi Hotel
                            </a>
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-lg-8">
                <!-- Welcome Section -->
                <div class="welcome-section" data-aos="fade-left">
                    <h4>
                        <i class="fas fa-star text-warning me-2"></i>
                        Selamat datang di <?php echo APP_NAME; ?>!
                    </h4>
                    <p class="mb-0">
                        Terima kasih telah mempercayai kami sebagai pilihan akomodasi Anda. 
                        Kelola booking dan nikmati layanan terbaik dari kami.
                    </p>
                </div>

                <!-- Booking Statistics -->
                <div class="row" data-aos="fade-left" data-aos-delay="100">
                    <div class="col-md-3 col-sm-6">
                        <div class="stats-card total">
                            <div class="stats-icon">
                                <i class="fas fa-calendar-alt"></i>
                            </div>
                            <div class="stats-number"><?php echo number_format($booking_stats['total']); ?></div>
                            <div class="stats-label">Total Booking</div>
                        </div>
                    </div>
                    
                    <div class="col-md-3 col-sm-6">
                        <div class="stats-card active">
                            <div class="stats-icon">
                                <i class="fas fa-check-circle"></i>
                            </div>
                            <div class="stats-number"><?php echo number_format($booking_stats['active']); ?></div>
                            <div class="stats-label">Booking Aktif</div>
                        </div>
                    </div>
                    
                    <div class="col-md-3 col-sm-6">
                        <div class="stats-card completed">
                            <div class="stats-icon">
                                <i class="fas fa-flag-checkered"></i>
                            </div>
                            <div class="stats-number"><?php echo number_format($booking_stats['completed']); ?></div>
                            <div class="stats-label">Selesai</div>
                        </div>
                    </div>
                    
                    <div class="col-md-3 col-sm-6">
                        <div class="stats-card pending">
                            <div class="stats-icon">
                                <i class="fas fa-clock"></i>
                            </div>
                            <div class="stats-number"><?php echo number_format($booking_stats['pending']); ?></div>
                            <div class="stats-label">Menunggu</div>
                        </div>
                    </div>
                </div>

                <!-- Total Spent -->
                <?php if ($total_spent > 0): ?>
                <div class="card" data-aos="fade-left" data-aos-delay="200">
                    <div class="card-body text-center">
                        <h5 class="text-muted">Total Pengeluaran</h5>
                        <h2 class="text-success mb-0">Rp <?php echo number_format($total_spent, 0, ',', '.'); ?></h2>
                        <small class="text-muted">dari <?php echo $booking_stats['completed']; ?> booking yang selesai</small>
                    </div>
                </div>
                <?php endif; ?>

                <!-- Active Bookings -->
                <div class="card" data-aos="fade-left" data-aos-delay="300">
                    <div class="card-header">
                        <h5 class="mb-0">
                            <i class="fas fa-calendar-check me-2"></i>Booking Aktif
                            <span class="badge bg-light text-dark ms-2"><?php echo count($active_bookings); ?></span>
                        </h5>
                    </div>
                    <div class="card-body p-0">
                        <?php if (empty($active_bookings)): ?>
                            <div class="text-center py-5">
                                <i class="fas fa-calendar-times fa-3x text-muted mb-3"></i>
                                <h5 class="text-muted">Tidak ada booking aktif</h5>
                                <p class="text-muted">Anda belum memiliki booking yang aktif saat ini.</p>
                                <a href="booking.php" class="btn btn-primary">
                                    <i class="fas fa-plus-circle me-2"></i>Buat Booking Baru
                                </a>
                            </div>
                        <?php else: ?>
                            <?php foreach ($active_bookings as $booking): ?>
                                <div class="booking-card <?php echo $booking['booking_status']; ?>">
                                    <div class="d-flex justify-content-between align-items-start">
                                        <div>
                                            <h6 class="mb-2">
                                                <strong>Booking #<?php echo htmlspecialchars($booking['booking_reference']); ?></strong>
                                                <span class="status-badge status-<?php echo $booking['booking_status']; ?>">
                                                    <?php echo ucfirst($booking['booking_status']); ?>
                                                </span>
                                            </h6>
                                            
                                            <div class="row">
                                                <div class="col-md-6">
                                                    <small><strong>Kamar:</strong> <?php echo htmlspecialchars($booking['room_number']); ?> - <?php echo htmlspecialchars($booking['type_name']); ?></small><br>
                                                    <small><strong>Check-in:</strong> <?php echo date('d F Y', strtotime($booking['check_in_date'])); ?></small>
                                                </div>
                                                <div class="col-md-6">
                                                    <small><strong>Check-out:</strong> <?php echo date('d F Y', strtotime($booking['check_out_date'])); ?></small><br>
                                                    <small><strong>Durasi:</strong> 
                                                        <?php 
                                                        $checkin = new DateTime($booking['check_in_date']);
                                                        $checkout = new DateTime($booking['check_out_date']);
                                                        echo $checkin->diff($checkout)->days . ' malam';
                                                        ?>
                                                    </small><br>
                                                    <small><strong>Tarif:</strong> Rp <?php echo number_format($booking['base_price'], 0, ',', '.'); ?>/malam</small>
                                                </div>
                                            </div>
                                        </div>
                                        <div>
                                            <a href="mybookings.php?id=<?php echo $booking['booking_id']; ?>" class="btn btn-outline-primary btn-sm">
                                                <i class="fas fa-eye me-1"></i>Detail
                                            </a>
                                        </div>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                            
                            <div class="text-center py-3">
                                <a href="mybookings.php" class="btn btn-outline-primary">
                                    <i class="fas fa-list me-2"></i>Lihat Semua Booking
                                </a>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>

        <!-- Upcoming Events -->
        <?php if (!empty($upcoming_events)): ?>
        <div class="row" data-aos="fade-up" data-aos-delay="400">
            <div class="col-12">
                <div class="card">
                    <div class="card-header">
                        <h5 class="mb-0">
                            <i class="fas fa-calendar-alt me-2"></i>Jadwal Mendatang
                        </h5>
                    </div>
                    <div class="card-body p-0">
                        <div class="table-responsive">
                            <table class="table table-hover mb-0">
                                <thead>
                                    <tr>
                                        <th>Booking</th>
                                        <th>Kamar</th>
                                        <th>Check-in</th>
                                        <th>Check-out</th>
                                        <th>Status</th>
                                        <th>Aksi</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($upcoming_events as $event): ?>
                                        <tr>
                                            <td>
                                                <strong>#<?php echo htmlspecialchars($event['booking_reference']); ?></strong>
                                            </td>
                                            <td>
                                                <span class="badge bg-info"><?php echo htmlspecialchars($event['room_number']); ?></span><br>
                                                <small><?php echo htmlspecialchars($event['type_name']); ?></small>
                                            </td>
                                            <td><?php echo date('d/m/Y', strtotime($event['check_in_date'])); ?></td>
                                            <td><?php echo date('d/m/Y', strtotime($event['check_out_date'])); ?></td>
                                            <td>
                                                <span class="status-badge status-<?php echo $event['booking_status']; ?>">
                                                    <?php echo ucfirst($event['booking_status']); ?>
                                                </span>
                                            </td>
                                            <td>
                                                <a href="mybookings.php" class="btn btn-outline-primary btn-sm">
                                                    <i class="fas fa-eye me-1"></i>Detail
                                                </a>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <?php endif; ?>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/aos@2.3.4/dist/aos.js"></script>
    <script>
        // Initialize AOS
        AOS.init({
            duration: 800,
            easing: 'ease-in-out',
            once: true
        });

        // Auto-hide alerts after 5 seconds
        setTimeout(function() {
            const alerts = document.querySelectorAll('.alert');
            alerts.forEach(function(alert) {
                const bsAlert = new bootstrap.Alert(alert);
                bsAlert.close();
            });
        }, 5000);

        // Animate statistics numbers
        function animateNumbers() {
            const numbers = document.querySelectorAll('.stats-number');
            numbers.forEach(function(number) {
                const target = parseInt(number.textContent.replace(/,/g, ''));
                let current = 0;
                const increment = target / 50;
                
                const timer = setInterval(function() {
                    current += increment;
                    if (current >= target) {
                        current = target;
                        clearInterval(timer);
                    }
                    number.textContent = Math.floor(current).toLocaleString();
                }, 20);
            });
        }

        // Run number animation after page load
        document.addEventListener('DOMContentLoaded', function() {
            setTimeout(animateNumbers, 500);
        });

        // Add hover effects to booking cards
        document.querySelectorAll('.booking-card').forEach(function(card) {
            card.addEventListener('mouseenter', function() {
                this.style.borderLeftWidth = '8px';
            });
            
            card.addEventListener('mouseleave', function() {
                this.style.borderLeftWidth = '5px';
            });
        });

        // Real-time updates (if needed)
        // Auto refresh dashboard every 5 minutes
        setTimeout(function() {
            location.reload();
        }, 300000);
    </script>
</body>
</html>
