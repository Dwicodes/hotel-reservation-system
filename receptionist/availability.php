<?php
/**
 * ============================================================================
 * HOTEL RESERVATION SYSTEM - RECEPTIONIST ROOM AVAILABILITY
 * ============================================================================
 * Version: 1.0
 * Date: 2019-07-26
 * Description: Room availability checking system
 * ============================================================================
 */

// Include configuration
require_once '../config.php';

// Check if user is logged in and has receptionist role
require_auth('receptionist');

// Initialize variables
$error_message = '';
$success_message = '';
$available_rooms = [];
$search_performed = false;
$check_in_date = '';
$check_out_date = '';

/**
 * Check room availability for given date range
 */
function checkRoomAvailability($check_in, $check_out) {
    global $conn;
    
    $stmt = $conn->prepare("
        SELECT r.*, rt.type_name, rt.bed_type, rt.max_guests,
               COUNT(CASE WHEN b.booking_status IN ('confirmed', 'checked-in') THEN 1 END) as active_bookings
        FROM rooms r
        JOIN room_types rt ON r.type_id = rt.type_id
        LEFT JOIN bookings b ON r.room_id = b.room_id 
            AND (
                (b.check_in_date <= ? AND b.check_out_date > ?) OR
                (b.check_in_date < ? AND b.check_out_date >= ?) OR
                (b.check_in_date >= ? AND b.check_out_date <= ?)
            )
            AND b.booking_status IN ('confirmed', 'checked-in', 'pending')
        GROUP BY r.room_id
        HAVING active_bookings = 0
        ORDER BY r.room_number ASC
    ");
    
    $stmt->bind_param("ssssss", $check_in, $check_in, $check_out, $check_out, $check_in, $check_out);
    $stmt->execute();
    $result = $stmt->get_result();
    $rooms = $result->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    
    return $rooms;
}

/**
 * Get all rooms with their current status
 */
function getAllRoomsStatus() {
    global $conn;
    
    $stmt = $conn->prepare("
        SELECT r.*, rt.type_name, rt.bed_type, rt.max_guests,
               b.booking_number,
               b.check_in_date,
               b.check_out_date,
               b.booking_status,
               CONCAT(u.first_name, ' ', u.last_name) as guest_name
        FROM rooms r
        JOIN room_types rt ON r.type_id = rt.type_id
        LEFT JOIN bookings b ON r.room_id = b.room_id 
            AND b.booking_status IN ('confirmed', 'checked-in')
            AND CURDATE() BETWEEN DATE(b.check_in_date) AND DATE(b.check_out_date)
        LEFT JOIN users u ON b.user_id = u.user_id
        ORDER BY r.room_number ASC
    ");
    
    $stmt->execute();
    $result = $stmt->get_result();
    $rooms = $result->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    
    return $rooms;
}

/**
 * Get room statistics
 */
function getRoomStatistics() {
    global $conn;
    
    $stats = [];
    
    // Total rooms
    $stmt = $conn->prepare("SELECT COUNT(*) as total FROM rooms");
    $stmt->execute();
    $result = $stmt->get_result();
    $stats['total'] = $result->fetch_assoc()['total'];
    $stmt->close();
    
    // Available rooms (today)
    $stmt = $conn->prepare("
        SELECT COUNT(*) as available 
        FROM rooms r
        WHERE r.status = 'available'
        AND r.room_id NOT IN (
            SELECT DISTINCT room_id 
            FROM bookings 
            WHERE booking_status IN ('confirmed', 'checked-in')
            AND CURDATE() BETWEEN DATE(check_in_date) AND DATE(check_out_date)
        )
    ");
    $stmt->execute();
    $result = $stmt->get_result();
    $stats['available'] = $result->fetch_assoc()['available'];
    $stmt->close();
    
    // Occupied rooms
    $stmt = $conn->prepare("SELECT COUNT(*) as occupied FROM rooms WHERE status = 'occupied'");
    $stmt->execute();
    $result = $stmt->get_result();
    $stats['occupied'] = $result->fetch_assoc()['occupied'];
    $stmt->close();
    
    // Maintenance rooms
    $stmt = $conn->prepare("SELECT COUNT(*) as maintenance FROM rooms WHERE status = 'maintenance'");
    $stmt->execute();
    $result = $stmt->get_result();
    $stats['maintenance'] = $result->fetch_assoc()['maintenance'];
    $stmt->close();
    
    return $stats;
}

/**
 * Get upcoming checkouts for availability planning
 */
function getUpcomingCheckouts($days = 7) {
    global $conn;
    
    $stmt = $conn->prepare("
        SELECT b.check_out_date, r.room_number, rt.type_name, 
               CONCAT(u.first_name, ' ', u.last_name) as guest_name
        FROM bookings b
        JOIN rooms r ON b.room_id = r.room_id
        JOIN room_types rt ON r.type_id = rt.type_id
        JOIN users u ON b.user_id = u.user_id
        WHERE b.booking_status = 'checked-in'
        AND DATE(b.check_out_date) BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL ? DAY)
        ORDER BY b.check_out_date ASC
    ");
    
    $stmt->bind_param("i", $days);
    $stmt->execute();
    $result = $stmt->get_result();
    $checkouts = $result->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    
    return $checkouts;
}

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Verify CSRF token
    if (!verify_csrf_token($_POST['csrf_token'] ?? '')) {
        $error_message = 'Invalid security token. Please try again.';
    } else {
        $check_in_date = sanitize_input($_POST['check_in_date']);
        $check_out_date = sanitize_input($_POST['check_out_date']);
        
        // Validate input
        if (empty($check_in_date) || empty($check_out_date)) {
            $error_message = 'Tanggal check-in dan check-out harus diisi.';
        } elseif (!DateTime::createFromFormat('Y-m-d', $check_in_date) || !DateTime::createFromFormat('Y-m-d', $check_out_date)) {
            $error_message = 'Format tanggal tidak valid.';
        } elseif (strtotime($check_in_date) >= strtotime($check_out_date)) {
            $error_message = 'Tanggal check-out harus setelah tanggal check-in.';
        } elseif (strtotime($check_in_date) < strtotime(date('Y-m-d'))) {
            $error_message = 'Tanggal check-in tidak boleh di masa lalu.';
        } else {
            // Check availability
            $available_rooms = checkRoomAvailability($check_in_date, $check_out_date);
            $search_performed = true;
            
            if (empty($available_rooms)) {
                $error_message = 'Tidak ada kamar yang tersedia untuk rentang tanggal tersebut.';
            }
        }
    }
}

// Get data for display
$all_rooms = getAllRoomsStatus();
$room_stats = getRoomStatistics();
$upcoming_checkouts = getUpcomingCheckouts();

// Calculate nights
$nights = 0;
if (!empty($check_in_date) && !empty($check_out_date)) {
    $checkin = new DateTime($check_in_date);
    $checkout = new DateTime($check_out_date);
    $nights = $checkin->diff($checkout)->days;
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Ketersediaan Kamar - <?php echo APP_NAME; ?></title>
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
            background: linear-gradient(135deg, #6f42c1 0%, #007bff 100%);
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
        
        .stats-card.total {
            border-left-color: #6f42c1;
        }
        
        .stats-card.available {
            border-left-color: #28a745;
        }
        
        .stats-card.occupied {
            border-left-color: #dc3545;
        }
        
        .stats-card.maintenance {
            border-left-color: #ffc107;
        }
        
        .stats-card .stats-icon {
            font-size: 2.5rem;
            margin-bottom: 15px;
        }
        
        .stats-card.total .stats-icon {
            color: #6f42c1;
        }
        
        .stats-card.available .stats-icon {
            color: #28a745;
        }
        
        .stats-card.occupied .stats-icon {
            color: #dc3545;
        }
        
        .stats-card.maintenance .stats-icon {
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
            background: linear-gradient(135deg, #6f42c1 0%, #007bff 100%);
            color: white;
            border-radius: 15px 15px 0 0 !important;
            font-weight: 600;
            padding: 15px 20px;
        }
        
        .form-control, .form-select {
            border-radius: 8px;
            border: 2px solid #e9ecef;
            transition: all 0.3s ease;
            padding: 12px 15px;
        }
        
        .form-control:focus, .form-select:focus {
            border-color: #6f42c1;
            box-shadow: 0 0 0 0.2rem rgba(111, 66, 193, 0.25);
        }
        
        .btn-primary {
            background: linear-gradient(135deg, #6f42c1 0%, #007bff 100%);
            border: none;
            border-radius: 8px;
            font-weight: 600;
            padding: 12px 25px;
            transition: all 0.3s ease;
        }
        
        .btn-primary:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(111, 66, 193, 0.4);
        }
        
        .btn-success {
            background: linear-gradient(135deg, #28a745 0%, #20c997 100%);
            border: none;
            border-radius: 8px;
            font-weight: 600;
            padding: 8px 20px;
        }
        
        .btn-outline-primary {
            border: 2px solid #6f42c1;
            color: #6f42c1;
            border-radius: 8px;
            font-weight: 600;
            padding: 8px 20px;
        }
        
        .alert {
            border-radius: 10px;
            border: none;
            margin-bottom: 20px;
        }
        
        .search-section {
            background: white;
            border-radius: 15px;
            padding: 25px;
            margin-bottom: 30px;
            box-shadow: 0 4px 15px rgba(0, 0, 0, 0.1);
        }
        
        .room-card {
            background: white;
            border-radius: 15px;
            padding: 20px;
            margin-bottom: 15px;
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.1);
            transition: all 0.3s ease;
            border-left: 5px solid #28a745;
        }
        
        .room-card:hover {
            transform: translateY(-3px);
            box-shadow: 0 6px 20px rgba(0, 0, 0, 0.15);
        }
        
        .room-status-card {
            background: white;
            border-radius: 10px;
            padding: 15px;
            margin-bottom: 10px;
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.1);
            transition: all 0.3s ease;
        }
        
        .room-status-card.available {
            border-left: 4px solid #28a745;
        }
        
        .room-status-card.occupied {
            border-left: 4px solid #dc3545;
        }
        
        .room-status-card.maintenance {
            border-left: 4px solid #ffc107;
        }
        
        .room-status-card:hover {
            transform: translateX(5px);
        }
        
        .status-badge {
            padding: 5px 12px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
            text-transform: uppercase;
        }
        
        .status-available {
            background-color: #d4edda;
            color: #155724;
        }
        
        .status-occupied {
            background-color: #f8d7da;
            color: #721c24;
        }
        
        .status-maintenance {
            background-color: #fff3cd;
            color: #856404;
        }
        
        .room-info {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 10px;
        }
        
        .room-details {
            font-size: 0.9rem;
            color: #6c757d;
        }
        
        .price-tag {
            font-size: 1.2rem;
            font-weight: bold;
            color: #28a745;
        }
        
        .table {
            background: white;
            border-radius: 10px;
            overflow: hidden;
        }
        
        .table thead th {
            background: linear-gradient(135deg, #6f42c1 0%, #007bff 100%);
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
            color: #6f42c1;
            text-decoration: none;
        }
        
        .breadcrumb-item.active {
            color: #6c757d;
        }
        
        .date-range-info {
            background: linear-gradient(135deg, #e3f2fd 0%, #f3e5f5 100%);
            border-radius: 10px;
            padding: 15px;
            margin-bottom: 20px;
            border-left: 4px solid #2196f3;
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
                <a href="dashboard.php" class="nav-link">
                    <i class="fas fa-tachometer-alt"></i>
                    Dashboard
                </a>
                <a href="availability.php" class="nav-link active">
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
                <li class="breadcrumb-item"><a href="dashboard.php"><i class="fas fa-home"></i> Dashboard</a></li>
                <li class="breadcrumb-item active">Ketersediaan Kamar</li>
            </ol>
        </nav>

        <!-- Page Header -->
        <div class="page-header" data-aos="fade-down">
            <div class="d-flex justify-content-between align-items-center">
                <div>
                    <h1><i class="fas fa-calendar-alt me-3"></i>Ketersediaan Kamar</h1>
                    <p>Cek ketersediaan kamar untuk tanggal tertentu</p>
                </div>
                <div>
                    <i class="fas fa-bed fa-3x opacity-50"></i>
                </div>
            </div>
        </div>

        <!-- Room Statistics -->
        <div class="row" data-aos="fade-up">
            <div class="col-md-3 col-sm-6">
                <div class="stats-card total">
                    <div class="stats-icon">
                        <i class="fas fa-door-open"></i>
                    </div>
                    <div class="stats-number"><?php echo number_format($room_stats['total']); ?></div>
                    <div class="stats-label">Total Kamar</div>
                </div>
            </div>
            
            <div class="col-md-3 col-sm-6">
                <div class="stats-card available">
                    <div class="stats-icon">
                        <i class="fas fa-bed"></i>
                    </div>
                    <div class="stats-number"><?php echo number_format($room_stats['available']); ?></div>
                    <div class="stats-label">Tersedia Hari Ini</div>
                </div>
            </div>
            
            <div class="col-md-3 col-sm-6">
                <div class="stats-card occupied">
                    <div class="stats-icon">
                        <i class="fas fa-user-friends"></i>
                    </div>
                    <div class="stats-number"><?php echo number_format($room_stats['occupied']); ?></div>
                    <div class="stats-label">Terisi</div>
                </div>
            </div>
            
            <div class="col-md-3 col-sm-6">
                <div class="stats-card maintenance">
                    <div class="stats-icon">
                        <i class="fas fa-tools"></i>
                    </div>
                    <div class="stats-number"><?php echo number_format($room_stats['maintenance']); ?></div>
                    <div class="stats-label">Maintenance</div>
                </div>
            </div>
        </div>

        <!-- Alerts -->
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
            <div class="col-lg-8">
                <!-- Search Form -->
                <div class="search-section" data-aos="fade-up">
                    <h4 class="mb-4">
                        <i class="fas fa-search me-2 text-primary"></i>
                        Cek Ketersediaan Kamar
                    </h4>
                    
                    <form method="POST" action="">
                        <input type="hidden" name="csrf_token" value="<?php echo generate_csrf_token(); ?>">
                        
                        <div class="row g-3">
                            <div class="col-md-4">
                                <label for="check_in_date" class="form-label">Tanggal Check-in *</label>
                                <input type="date" class="form-control" id="check_in_date" name="check_in_date" 
                                       value="<?php echo htmlspecialchars($check_in_date); ?>" 
                                       min="<?php echo date('Y-m-d'); ?>" required>
                            </div>
                            
                            <div class="col-md-4">
                                <label for="check_out_date" class="form-label">Tanggal Check-out *</label>
                                <input type="date" class="form-control" id="check_out_date" name="check_out_date" 
                                       value="<?php echo htmlspecialchars($check_out_date); ?>" 
                                       min="<?php echo date('Y-m-d', strtotime('+1 day')); ?>" required>
                            </div>
                            
                            <div class="col-md-4 d-flex align-items-end">
                                <button type="submit" class="btn btn-primary w-100">
                                    <i class="fas fa-search me-2"></i>Cek Ketersediaan
                                </button>
                            </div>
                        </div>
                        
                        <?php if ($nights > 0): ?>
                        <div class="mt-3">
                            <small class="text-muted">
                                <i class="fas fa-moon me-1"></i>
                                Durasi: <?php echo $nights; ?> malam
                            </small>
                        </div>
                        <?php endif; ?>
                    </form>
                </div>

                <!-- Search Results -->
                <?php if ($search_performed): ?>
                <div class="date-range-info" data-aos="fade-up">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <h6 class="mb-1">
                                <i class="fas fa-calendar me-2"></i>
                                Hasil Pencarian
                            </h6>
                            <span><?php echo date('d F Y', strtotime($check_in_date)); ?> - <?php echo date('d F Y', strtotime($check_out_date)); ?></span>
                            <span class="ms-2">(<strong><?php echo $nights; ?> malam</strong>)</span>
                        </div>
                        <div>
                            <span class="badge bg-success fs-6"><?php echo count($available_rooms); ?> kamar tersedia</span>
                        </div>
                    </div>
                </div>

                <?php if (!empty($available_rooms)): ?>
                <div class="row" data-aos="fade-up" data-aos-delay="200">
                    <?php foreach ($available_rooms as $room): ?>
                        <div class="col-md-6">
                            <div class="room-card">
                                <div class="room-info">
                                    <div>
                                        <h5 class="mb-1">Kamar <?php echo htmlspecialchars($room['room_number']); ?></h5>
                                        <span class="status-badge status-available">Tersedia</span>
                                    </div>
                                    <div class="price-tag">
                                        Rp <?php echo number_format($room['price_per_night'], 0, ',', '.'); ?>/malam
                                    </div>
                                </div>
                                
                                <div class="room-details">
                                    <div class="row">
                                        <div class="col-6">
                                            <small><strong>Tipe:</strong> <?php echo htmlspecialchars($room['type_name']); ?></small><br>
                                            <small><strong>Kasur:</strong> <?php echo htmlspecialchars($room['bed_type']); ?></small>
                                        </div>
                                        <div class="col-6">
                                            <small><strong>Kapasitas:</strong> <?php echo $room['max_guests']; ?> orang</small><br>
                                            <small><strong>Lantai:</strong> <?php echo $room['floor']; ?></small>
                                        </div>
                                    </div>
                                </div>
                                
                                <?php if (!empty($room['amenities'])): ?>
                                <div class="mt-2">
                                    <small><strong>Fasilitas:</strong> <?php echo htmlspecialchars($room['amenities']); ?></small>
                                </div>
                                <?php endif; ?>
                                
                                <div class="mt-3">
                                    <div class="d-flex justify-content-between align-items-center">
                                        <div>
                                            <strong class="text-success">
                                                Total: Rp <?php echo number_format($room['price_per_night'] * $nights, 0, ',', '.'); ?>
                                            </strong>
                                            <small class="text-muted"> (<?php echo $nights; ?> malam)</small>
                                        </div>
                                        <div>
                                            <button type="button" class="btn btn-success btn-sm" 
                                                    onclick="bookRoom(<?php echo $room['room_id']; ?>, '<?php echo htmlspecialchars($room['room_number']); ?>')">
                                                <i class="fas fa-plus me-1"></i>Booking
                                            </button>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
                <?php endif; ?>
                <?php endif; ?>
            </div>

            <!-- Sidebar -->
            <div class="col-lg-4">
                <!-- Current Room Status -->
                <div class="card" data-aos="fade-left">
                    <div class="card-header">
                        <h5 class="mb-0">
                            <i class="fas fa-list me-2"></i>Status Kamar Saat Ini
                        </h5>
                    </div>
                    <div class="card-body p-0" style="max-height: 400px; overflow-y: auto;">
                        <?php foreach ($all_rooms as $room): ?>
                            <div class="room-status-card <?php echo $room['status']; ?>">
                                <div class="d-flex justify-content-between align-items-center">
                                    <div>
                                        <strong>Kamar <?php echo htmlspecialchars($room['room_number']); ?></strong>
                                        <span class="status-badge status-<?php echo $room['status']; ?>">
                                            <?php echo ucfirst($room['status']); ?>
                                        </span>
                                        <br>
                                        <small class="text-muted"><?php echo htmlspecialchars($room['type_name']); ?></small>
                                        
                                        <?php if ($room['guest_name']): ?>
                                            <br>
                                            <small><strong>Tamu:</strong> <?php echo htmlspecialchars($room['guest_name']); ?></small>
                                            <?php if ($room['check_out_date']): ?>
                                                <br>
                                                <small><strong>Check-out:</strong> <?php echo date('d/m/Y', strtotime($room['check_out_date'])); ?></small>
                                            <?php endif; ?>
                                        <?php endif; ?>
                                    </div>
                                    <div>
                                        <small class="text-muted">Rp <?php echo number_format($room['price_per_night'], 0, ',', '.'); ?></small>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>

                <!-- Upcoming Checkouts -->
                <?php if (!empty($upcoming_checkouts)): ?>
                <div class="card" data-aos="fade-left" data-aos-delay="200">
                    <div class="card-header">
                        <h5 class="mb-0">
                            <i class="fas fa-clock me-2"></i>Check-out 7 Hari Ke Depan
                        </h5>
                    </div>
                    <div class="card-body p-0">
                        <div class="table-responsive">
                            <table class="table table-sm mb-0">
                                <thead>
                                    <tr>
                                        <th>Tanggal</th>
                                        <th>Kamar</th>
                                        <th>Tamu</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($upcoming_checkouts as $checkout): ?>
                                        <tr>
                                            <td>
                                                <small><?php echo date('d/m', strtotime($checkout['check_out_date'])); ?></small>
                                            </td>
                                            <td>
                                                <span class="badge bg-warning text-dark"><?php echo htmlspecialchars($checkout['room_number']); ?></span><br>
                                                <small><?php echo htmlspecialchars($checkout['type_name']); ?></small>
                                            </td>
                                            <td>
                                                <small><?php echo htmlspecialchars($checkout['guest_name']); ?></small>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
                <?php endif; ?>

                <!-- Quick Actions -->
                <div class="card" data-aos="fade-left" data-aos-delay="400">
                    <div class="card-header">
                        <h5 class="mb-0">
                            <i class="fas fa-bolt me-2"></i>Aksi Cepat
                        </h5>
                    </div>
                    <div class="card-body">
                        <div class="d-grid gap-2">
                            <button type="button" class="btn btn-outline-primary" onclick="setTodayDates()">
                                <i class="fas fa-calendar-day me-2"></i>Cek Hari Ini
                            </button>
                            <button type="button" class="btn btn-outline-primary" onclick="setTomorrowDates()">
                                <i class="fas fa-calendar-plus me-2"></i>Cek Besok
                            </button>
                            <button type="button" class="btn btn-outline-primary" onclick="setWeekendDates()">
                                <i class="fas fa-calendar-week me-2"></i>Cek Weekend
                            </button>
                            <a href="checkin.php" class="btn btn-success">
                                <i class="fas fa-sign-in-alt me-2"></i>Check-in Tamu
                            </a>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/aos@2.3.4/dist/aos.js"></script>
    <script>
        // Initialize AOS
        AOS.init({
            duration: 600,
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

        // Form validation
        document.addEventListener('DOMContentLoaded', function() {
            const checkinInput = document.getElementById('check_in_date');
            const checkoutInput = document.getElementById('check_out_date');
            
            // Update checkout minimum date when checkin date changes
            checkinInput.addEventListener('change', function() {
                const checkinDate = new Date(this.value);
                const nextDay = new Date(checkinDate);
                nextDay.setDate(nextDay.getDate() + 1);
                checkoutInput.min = nextDay.toISOString().split('T')[0];
                
                // Clear checkout if it's before the new minimum
                if (checkoutInput.value && new Date(checkoutInput.value) <= checkinDate) {
                    checkoutInput.value = '';
                }
            });
        });

        // Quick date setters
        function setTodayDates() {
            const today = new Date().toISOString().split('T')[0];
            const tomorrow = new Date();
            tomorrow.setDate(tomorrow.getDate() + 1);
            const tomorrowStr = tomorrow.toISOString().split('T')[0];
            
            document.getElementById('check_in_date').value = today;
            document.getElementById('check_out_date').value = tomorrowStr;
        }

        function setTomorrowDates() {
            const tomorrow = new Date();
            tomorrow.setDate(tomorrow.getDate() + 1);
            const dayAfter = new Date();
            dayAfter.setDate(dayAfter.getDate() + 2);
            
            document.getElementById('check_in_date').value = tomorrow.toISOString().split('T')[0];
            document.getElementById('check_out_date').value = dayAfter.toISOString().split('T')[0];
        }

        function setWeekendDates() {
            const today = new Date();
            const dayOfWeek = today.getDay(); // 0 = Sunday, 6 = Saturday
            
            // Calculate next Friday
            const daysUntilFriday = (5 - dayOfWeek + 7) % 7;
            if (daysUntilFriday === 0 && today.getDay() !== 5) {
                daysUntilFriday = 7; // If today is not Friday, get next Friday
            }
            
            const friday = new Date(today);
            friday.setDate(today.getDate() + daysUntilFriday);
            
            const sunday = new Date(friday);
            sunday.setDate(friday.getDate() + 2);
            
            document.getElementById('check_in_date').value = friday.toISOString().split('T')[0];
            document.getElementById('check_out_date').value = sunday.toISOString().split('T')[0];
        }

        // Book room function
        function bookRoom(roomId, roomNumber) {
            const checkinDate = document.getElementById('check_in_date').value;
            const checkoutDate = document.getElementById('check_out_date').value;
            
            if (!checkinDate || !checkoutDate) {
                alert('Harap pilih tanggal check-in dan check-out terlebih dahulu.');
                return;
            }
            
            if (confirm(`Apakah Anda ingin membuat booking untuk Kamar ${roomNumber}?\n\nCheck-in: ${checkinDate}\nCheck-out: ${checkoutDate}`)) {
                // Redirect to booking form with pre-filled data
                const params = new URLSearchParams({
                    room_id: roomId,
                    room_number: roomNumber,
                    check_in_date: checkinDate,
                    check_out_date: checkoutDate
                });
                
                // You can redirect to a booking page here
                window.location.href = `booking.php?${params.toString()}`;
                // For now, just show alert
                alert('Fitur booking akan segera tersedia!');
            }
        }

        // Animate statistics numbers
        function animateNumbers() {
            const numbers = document.querySelectorAll('.stats-number');
            numbers.forEach(function(number) {
                const target = parseInt(number.textContent.replace(/,/g, ''));
                let current = 0;
                const increment = target / 30;
                
                const timer = setInterval(function() {
                    current += increment;
                    if (current >= target) {
                        current = target;
                        clearInterval(timer);
                    }
                    number.textContent = Math.floor(current).toLocaleString();
                }, 50);
            });
        }

        // Run number animation after page load
        document.addEventListener('DOMContentLoaded', function() {
            setTimeout(animateNumbers, 500);
        });
    </script>
</body>
</html>
