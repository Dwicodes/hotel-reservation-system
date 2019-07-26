<?php
/**
 * ============================================================================
 * HOTEL RESERVATION SYSTEM - RECEPTIONIST DASHBOARD
 * ============================================================================
 * Version: 1.0
 * Date: 2019-07-26
 * Description: Main dashboard for receptionist users
 * ============================================================================
 */

// Include configuration
require_once '../config.php';

// Check if user is logged in and has receptionist role
require_auth('receptionist');

// Initialize variables
$error_message = '';
$success_message = '';

/**
 * Get active bookings count
 */
function getActiveBookingsCount() {
    global $conn;
    
    $stmt = $conn->prepare("
        SELECT COUNT(*) as count 
        FROM bookings 
        WHERE booking_status IN ('confirmed', 'checked-in', 'pending')
    ");
    $stmt->execute();
    $result = $stmt->get_result();
    $data = $result->fetch_assoc();
    $stmt->close();
    
    return $data['count'];
}

/**
 * Get available rooms count
 */
function getAvailableRoomsCount() {
    global $conn;
    
    $stmt = $conn->prepare("
        SELECT COUNT(*) as count 
        FROM rooms 
        WHERE status = 'available'
    ");
    $stmt->execute();
    $result = $stmt->get_result();
    $data = $result->fetch_assoc();
    $stmt->close();
    
    return $data['count'];
}

/**
 * Get current guests count (checked-in)
 */
function getCurrentGuestsCount() {
    global $conn;
    
    $stmt = $conn->prepare("
        SELECT COUNT(DISTINCT b.user_id) as count 
        FROM bookings b 
        WHERE b.booking_status = 'checked-in'
    ");
    $stmt->execute();
    $result = $stmt->get_result();
    $data = $result->fetch_assoc();
    $stmt->close();
    
    return $data['count'];
}

/**
 * Get occupied rooms count
 */
function getOccupiedRoomsCount() {
    global $conn;
    
    $stmt = $conn->prepare("
        SELECT COUNT(*) as count 
        FROM rooms 
        WHERE status = 'occupied'
    ");
    $stmt->execute();
    $result = $stmt->get_result();
    $data = $result->fetch_assoc();
    $stmt->close();
    
    return $data['count'];
}

/**
 * Get today's check-ins
 */
function getTodayCheckins() {
    global $conn;
    
    $stmt = $conn->prepare("
        SELECT COUNT(*) as count 
        FROM bookings 
        WHERE DATE(check_in_date) = CURDATE() 
        AND booking_status IN ('confirmed', 'checked-in')
    ");
    $stmt->execute();
    $result = $stmt->get_result();
    $data = $result->fetch_assoc();
    $stmt->close();
    
    return $data['count'];
}

/**
 * Get today's check-outs
 */
function getTodayCheckouts() {
    global $conn;
    
    $stmt = $conn->prepare("
        SELECT COUNT(*) as count 
        FROM bookings 
        WHERE DATE(check_out_date) = CURDATE() 
        AND booking_status IN ('checked-in', 'checked-out')
    ");
    $stmt->execute();
    $result = $stmt->get_result();
    $data = $result->fetch_assoc();
    $stmt->close();
    
    return $data['count'];
}

/**
 * Get pending bookings
 */
function getPendingBookings() {
    global $conn;
    
    $stmt = $conn->prepare("
        SELECT b.*, u.first_name, u.last_name, u.email, r.room_number, rt.type_name
        FROM bookings b
        JOIN users u ON b.user_id = u.user_id
        JOIN rooms r ON b.room_id = r.room_id
        JOIN room_types rt ON r.type_id = rt.type_id
        WHERE b.booking_status = 'pending'
        ORDER BY b.created_at DESC
        LIMIT 5
    ");
    $stmt->execute();
    $result = $stmt->get_result();
    $bookings = $result->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    
    return $bookings;
}

/**
 * Get today's arrivals
 */
function getTodayArrivals() {
    global $conn;
    
    $stmt = $conn->prepare("
        SELECT b.*, u.first_name, u.last_name, u.email, r.room_number, rt.type_name
        FROM bookings b
        JOIN users u ON b.user_id = u.user_id
        JOIN rooms r ON b.room_id = r.room_id
        JOIN room_types rt ON r.type_id = rt.type_id
        WHERE DATE(b.check_in_date) = CURDATE() 
        AND b.booking_status = 'confirmed'
        ORDER BY b.check_in_date ASC
        LIMIT 5
    ");
    $stmt->execute();
    $result = $stmt->get_result();
    $arrivals = $result->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    
    return $arrivals;
}

/**
 * Get today's departures
 */
function getTodayDepartures() {
    global $conn;
    
    $stmt = $conn->prepare("
        SELECT b.*, u.first_name, u.last_name, u.email, r.room_number, rt.type_name
        FROM bookings b
        JOIN users u ON b.user_id = u.user_id
        JOIN rooms r ON b.room_id = r.room_id
        JOIN room_types rt ON r.type_id = rt.type_id
        WHERE DATE(b.check_out_date) = CURDATE() 
        AND b.booking_status = 'checked-in'
        ORDER BY b.check_out_date ASC
        LIMIT 5
    ");
    $stmt->execute();
    $result = $stmt->get_result();
    $departures = $result->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    
    return $departures;
}

// Get dashboard data
$active_bookings = getActiveBookingsCount();
$available_rooms = getAvailableRoomsCount();
$current_guests = getCurrentGuestsCount();
$occupied_rooms = getOccupiedRoomsCount();
$today_checkins = getTodayCheckins();
$today_checkouts = getTodayCheckouts();
$pending_bookings = getPendingBookings();
$today_arrivals = getTodayArrivals();
$today_departures = getTodayDepartures();

// Calculate total rooms
$total_rooms_stmt = $conn->prepare("SELECT COUNT(*) as count FROM rooms");
$total_rooms_stmt->execute();
$total_rooms_result = $total_rooms_stmt->get_result();
$total_rooms = $total_rooms_result->fetch_assoc()['count'];
$total_rooms_stmt->close();

// Calculate occupancy rate
$occupancy_rate = $total_rooms > 0 ? round(($occupied_rooms / $total_rooms) * 100, 1) : 0;
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard Resepsionis - <?php echo APP_NAME; ?></title>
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
            background: linear-gradient(135deg, #28a745 0%, #20c997 100%);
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
            background: linear-gradient(135deg, #28a745 0%, #20c997 100%);
            color: white;
            padding: 30px;
            border-radius: 10px;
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
        
        .stats-card.primary {
            border-left-color: #007bff;
        }
        
        .stats-card.success {
            border-left-color: #28a745;
        }
        
        .stats-card.warning {
            border-left-color: #ffc107;
        }
        
        .stats-card.info {
            border-left-color: #17a2b8;
        }
        
        .stats-card.danger {
            border-left-color: #dc3545;
        }
        
        .stats-card .stats-icon {
            font-size: 2.5rem;
            margin-bottom: 15px;
        }
        
        .stats-card.primary .stats-icon {
            color: #007bff;
        }
        
        .stats-card.success .stats-icon {
            color: #28a745;
        }
        
        .stats-card.warning .stats-icon {
            color: #ffc107;
        }
        
        .stats-card.info .stats-icon {
            color: #17a2b8;
        }
        
        .stats-card.danger .stats-icon {
            color: #dc3545;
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
            background: linear-gradient(135deg, #28a745 0%, #20c997 100%);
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
        
        .table {
            background: white;
            border-radius: 10px;
            overflow: hidden;
        }
        
        .table thead th {
            background: linear-gradient(135deg, #28a745 0%, #20c997 100%);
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
        
        .occupancy-meter {
            background: #e9ecef;
            border-radius: 10px;
            height: 20px;
            overflow: hidden;
            margin-top: 10px;
        }
        
        .occupancy-fill {
            height: 100%;
            background: linear-gradient(135deg, #28a745 0%, #20c997 100%);
            transition: width 0.8s ease;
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
            border-color: #28a745;
            color: #28a745;
            transform: translateY(-3px);
            box-shadow: 0 6px 20px rgba(40, 167, 69, 0.2);
        }
        
        .quick-action-btn i {
            font-size: 2rem;
            margin-bottom: 10px;
            display: block;
        }
        
        .breadcrumb {
            background: none;
            padding: 0;
            margin-bottom: 20px;
        }
        
        .breadcrumb-item a {
            color: #28a745;
            text-decoration: none;
        }
        
        .breadcrumb-item.active {
            color: #6c757d;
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
        }
    </style>
</head>
<body>
    <!-- Sidebar -->
    <div class="sidebar position-fixed">
        <div class="d-flex flex-column">
            <div class="p-4 text-center border-bottom border-light border-opacity-25">
                <h4 class="text-white mb-0">
                    <i class="fas fa-hotel me-2"></i>
                    Resepsionis
                </h4>
                <small class="text-white-50">Panel Kontrol</small>
            </div>
            
            <nav class="nav flex-column py-3">
                <a href="dashboard.php" class="nav-link active">
                    <i class="fas fa-tachometer-alt"></i>
                    Dashboard
                </a>
                <a href="availability.php" class="nav-link">
                    <i class="fas fa-calendar-alt"></i>
                    Ketersediaan
                </a>
                <a href="checkin.php" class="nav-link">
                    <i class="fas fa-sign-in-alt"></i>
                    Check-in
                </a>
                <a href="checkout.php" class="nav-link">
                    <i class="fas fa-sign-out-alt"></i>
                    Check-out
                </a>
                <a href="#" class="nav-link">
                    <i class="fas fa-users"></i>
                    Tamu
                </a>
                <a href="#" class="nav-link">
                    <i class="fas fa-calendar-check"></i>
                    Reservasi
                </a>
                <a href="#" class="nav-link">
                    <i class="fas fa-chart-line"></i>
                    Laporan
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
                    <h1><i class="fas fa-tachometer-alt me-3"></i>Dashboard Resepsionis</h1>
                    <p>Selamat datang, <?php echo htmlspecialchars($_SESSION['first_name'] . ' ' . $_SESSION['last_name']); ?>!</p>
                    <small>Tanggal: <?php echo date('d F Y, H:i'); ?> WIB</small>
                </div>
                <div>
                    <i class="fas fa-hotel fa-3x opacity-50"></i>
                </div>
            </div>
        </div>

        <!-- Quick Actions -->
        <div class="quick-actions" data-aos="fade-up">
            <a href="checkin.php" class="quick-action-btn">
                <i class="fas fa-sign-in-alt text-success"></i>
                <strong>Check-in</strong><br>
                <small>Registrasi Tamu</small>
            </a>
            <a href="checkout.php" class="quick-action-btn">
                <i class="fas fa-sign-out-alt text-info"></i>
                <strong>Check-out</strong><br>
                <small>Pembayaran & Keluar</small>
            </a>
            <a href="availability.php" class="quick-action-btn">
                <i class="fas fa-calendar-alt text-primary"></i>
                <strong>Ketersediaan</strong><br>
                <small>Cek Kamar Tersedia</small>
            </a>
            <a href="#" class="quick-action-btn">
                <i class="fas fa-plus text-warning"></i>
                <strong>Booking Baru</strong><br>
                <small>Tambah Reservasi</small>
            </a>
        </div>

        <!-- Statistics Cards -->
        <div class="row" data-aos="fade-up" data-aos-delay="100">
            <div class="col-md-3 col-sm-6">
                <div class="stats-card primary">
                    <div class="stats-icon">
                        <i class="fas fa-calendar-check"></i>
                    </div>
                    <div class="stats-number"><?php echo number_format($active_bookings); ?></div>
                    <div class="stats-label">Booking Aktif</div>
                </div>
            </div>
            
            <div class="col-md-3 col-sm-6">
                <div class="stats-card success">
                    <div class="stats-icon">
                        <i class="fas fa-bed"></i>
                    </div>
                    <div class="stats-number"><?php echo number_format($available_rooms); ?></div>
                    <div class="stats-label">Kamar Tersedia</div>
                </div>
            </div>
            
            <div class="col-md-3 col-sm-6">
                <div class="stats-card info">
                    <div class="stats-icon">
                        <i class="fas fa-users"></i>
                    </div>
                    <div class="stats-number"><?php echo number_format($current_guests); ?></div>
                    <div class="stats-label">Tamu Menginap</div>
                </div>
            </div>
            
            <div class="col-md-3 col-sm-6">
                <div class="stats-card warning">
                    <div class="stats-icon">
                        <i class="fas fa-door-open"></i>
                    </div>
                    <div class="stats-number"><?php echo number_format($occupied_rooms); ?></div>
                    <div class="stats-label">Kamar Terisi</div>
                </div>
            </div>
        </div>

        <!-- Today's Activity Cards -->
        <div class="row" data-aos="fade-up" data-aos-delay="200">
            <div class="col-md-6">
                <div class="stats-card success">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <div class="stats-icon">
                                <i class="fas fa-sign-in-alt"></i>
                            </div>
                            <div class="stats-number"><?php echo number_format($today_checkins); ?></div>
                            <div class="stats-label">Check-in Hari Ini</div>
                        </div>
                    </div>
                </div>
            </div>
            
            <div class="col-md-6">
                <div class="stats-card danger">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <div class="stats-icon">
                                <i class="fas fa-sign-out-alt"></i>
                            </div>
                            <div class="stats-number"><?php echo number_format($today_checkouts); ?></div>
                            <div class="stats-label">Check-out Hari Ini</div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Occupancy Rate -->
        <div class="row" data-aos="fade-up" data-aos-delay="300">
            <div class="col-12">
                <div class="card">
                    <div class="card-header">
                        <h5 class="mb-0">
                            <i class="fas fa-chart-bar me-2"></i>Tingkat Hunian Hotel
                        </h5>
                    </div>
                    <div class="card-body">
                        <div class="d-flex justify-content-between align-items-center mb-2">
                            <span><strong>Occupancy Rate</strong></span>
                            <span class="badge bg-primary fs-6"><?php echo $occupancy_rate; ?>%</span>
                        </div>
                        <div class="occupancy-meter">
                            <div class="occupancy-fill" style="width: <?php echo $occupancy_rate; ?>%"></div>
                        </div>
                        <div class="row mt-3">
                            <div class="col-4 text-center">
                                <small class="text-muted">Total Kamar</small><br>
                                <strong><?php echo $total_rooms; ?></strong>
                            </div>
                            <div class="col-4 text-center">
                                <small class="text-muted">Kamar Terisi</small><br>
                                <strong><?php echo $occupied_rooms; ?></strong>
                            </div>
                            <div class="col-4 text-center">
                                <small class="text-muted">Kamar Tersedia</small><br>
                                <strong><?php echo $available_rooms; ?></strong>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Data Tables Row -->
        <div class="row" data-aos="fade-up" data-aos-delay="400">
            <!-- Pending Bookings -->
            <div class="col-lg-6">
                <div class="card">
                    <div class="card-header">
                        <h5 class="mb-0">
                            <i class="fas fa-clock me-2"></i>Booking Menunggu Konfirmasi
                            <span class="badge bg-light text-dark ms-2"><?php echo count($pending_bookings); ?></span>
                        </h5>
                    </div>
                    <div class="card-body p-0">
                        <?php if (empty($pending_bookings)): ?>
                            <div class="text-center py-4">
                                <i class="fas fa-check-circle fa-3x text-success mb-3"></i>
                                <p class="text-muted">Tidak ada booking yang menunggu konfirmasi.</p>
                            </div>
                        <?php else: ?>
                            <div class="table-responsive">
                                <table class="table table-hover mb-0">
                                    <thead>
                                        <tr>
                                            <th>Tamu</th>
                                            <th>Kamar</th>
                                            <th>Check-in</th>
                                            <th>Status</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($pending_bookings as $booking): ?>
                                            <tr>
                                                <td>
                                                    <div>
                                                        <strong><?php echo htmlspecialchars($booking['first_name'] . ' ' . $booking['last_name']); ?></strong><br>
                                                        <small class="text-muted"><?php echo htmlspecialchars($booking['email']); ?></small>
                                                    </div>
                                                </td>
                                                <td>
                                                    <span class="badge bg-info"><?php echo htmlspecialchars($booking['room_number']); ?></span><br>
                                                    <small><?php echo htmlspecialchars($booking['type_name']); ?></small>
                                                </td>
                                                <td><?php echo date('d/m/Y', strtotime($booking['check_in_date'])); ?></td>
                                                <td>
                                                    <span class="status-badge status-pending">Pending</span>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <!-- Today's Arrivals -->
            <div class="col-lg-6">
                <div class="card">
                    <div class="card-header">
                        <h5 class="mb-0">
                            <i class="fas fa-plane-arrival me-2"></i>Kedatangan Hari Ini
                            <span class="badge bg-light text-dark ms-2"><?php echo count($today_arrivals); ?></span>
                        </h5>
                    </div>
                    <div class="card-body p-0">
                        <?php if (empty($today_arrivals)): ?>
                            <div class="text-center py-4">
                                <i class="fas fa-calendar-day fa-3x text-info mb-3"></i>
                                <p class="text-muted">Tidak ada kedatangan tamu hari ini.</p>
                            </div>
                        <?php else: ?>
                            <div class="table-responsive">
                                <table class="table table-hover mb-0">
                                    <thead>
                                        <tr>
                                            <th>Tamu</th>
                                            <th>Kamar</th>
                                            <th>Waktu</th>
                                            <th>Status</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($today_arrivals as $arrival): ?>
                                            <tr>
                                                <td>
                                                    <div>
                                                        <strong><?php echo htmlspecialchars($arrival['first_name'] . ' ' . $arrival['last_name']); ?></strong><br>
                                                        <small class="text-muted"><?php echo htmlspecialchars($arrival['email']); ?></small>
                                                    </div>
                                                </td>
                                                <td>
                                                    <span class="badge bg-success"><?php echo htmlspecialchars($arrival['room_number']); ?></span><br>
                                                    <small><?php echo htmlspecialchars($arrival['type_name']); ?></small>
                                                </td>
                                                <td><?php echo date('H:i', strtotime($arrival['check_in_date'])); ?></td>
                                                <td>
                                                    <span class="status-badge status-confirmed">Confirmed</span>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>

        <!-- Today's Departures -->
        <?php if (!empty($today_departures)): ?>
        <div class="row" data-aos="fade-up" data-aos-delay="500">
            <div class="col-12">
                <div class="card">
                    <div class="card-header">
                        <h5 class="mb-0">
                            <i class="fas fa-plane-departure me-2"></i>Keberangkatan Hari Ini
                            <span class="badge bg-light text-dark ms-2"><?php echo count($today_departures); ?></span>
                        </h5>
                    </div>
                    <div class="card-body p-0">
                        <div class="table-responsive">
                            <table class="table table-hover mb-0">
                                <thead>
                                    <tr>
                                        <th>Tamu</th>
                                        <th>Kamar</th>
                                        <th>Check-in</th>
                                        <th>Check-out</th>
                                        <th>Lama Menginap</th>
                                        <th>Status</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($today_departures as $departure): ?>
                                        <tr>
                                            <td>
                                                <div>
                                                    <strong><?php echo htmlspecialchars($departure['first_name'] . ' ' . $departure['last_name']); ?></strong><br>
                                                    <small class="text-muted"><?php echo htmlspecialchars($departure['email']); ?></small>
                                                </div>
                                            </td>
                                            <td>
                                                <span class="badge bg-warning text-dark"><?php echo htmlspecialchars($departure['room_number']); ?></span><br>
                                                <small><?php echo htmlspecialchars($departure['type_name']); ?></small>
                                            </td>
                                            <td><?php echo date('d/m/Y', strtotime($departure['check_in_date'])); ?></td>
                                            <td><?php echo date('H:i', strtotime($departure['check_out_date'])); ?></td>
                                            <td>
                                                <?php 
                                                $checkin = new DateTime($departure['check_in_date']);
                                                $checkout = new DateTime($departure['check_out_date']);
                                                $diff = $checkin->diff($checkout);
                                                echo $diff->days . ' hari';
                                                ?>
                                            </td>
                                            <td>
                                                <span class="status-badge status-checked-in">Checked-in</span>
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

        // Auto refresh page every 5 minutes
        setTimeout(function() {
            location.reload();
        }, 300000);

        // Real-time clock update
        function updateClock() {
            const now = new Date();
            const options = { 
                year: 'numeric', 
                month: 'long', 
                day: 'numeric',
                hour: '2-digit',
                minute: '2-digit'
            };
            const timeString = now.toLocaleDateString('id-ID', options) + ' WIB';
            
            const clockElement = document.querySelector('.page-header small');
            if (clockElement) {
                clockElement.textContent = 'Tanggal: ' + timeString;
            }
        }

        // Update clock every minute
        setInterval(updateClock, 60000);

        // Animate numbers on load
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

        // Animate occupancy meter
        document.addEventListener('DOMContentLoaded', function() {
            const occupancyFill = document.querySelector('.occupancy-fill');
            if (occupancyFill) {
                const targetWidth = occupancyFill.style.width;
                occupancyFill.style.width = '0%';
                
                setTimeout(function() {
                    occupancyFill.style.width = targetWidth;
                }, 1000);
            }
        });
    </script>
</body>
</html>
