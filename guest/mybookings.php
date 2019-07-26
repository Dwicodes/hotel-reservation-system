<?php
/**
 * ============================================================================
 * HOTEL RESERVATION SYSTEM - GUEST MY BOOKINGS
 * ============================================================================
 * Version: 1.0
 * Date: 2019-07-26
 * Description: Display guest's booking history and manage bookings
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
 * Get guest's bookings with room details
 */
function getGuestBookings($user_id, $status_filter = '', $limit = null) {
    global $conn;
    
    $where_clause = "WHERE b.user_id = ?";
    $params = [$user_id];
    $types = "i";
    
    if (!empty($status_filter)) {
        $where_clause .= " AND b.booking_status = ?";
        $params[] = $status_filter;
        $types .= "s";
    }
    
    $limit_clause = $limit ? "LIMIT " . intval($limit) : "";
    
    $stmt = $conn->prepare("
        SELECT b.*, r.room_number, r.price_per_night, rt.type_name,
               rt.max_guests, rt.bed_type, u.first_name, u.last_name, u.email,
               DATEDIFF(b.check_out_date, b.check_in_date) as nights
        FROM bookings b
        JOIN rooms r ON b.room_id = r.room_id
        JOIN room_types rt ON r.type_id = rt.type_id
        JOIN users u ON b.user_id = u.user_id
        {$where_clause}
        ORDER BY b.created_at DESC
        {$limit_clause}
    ");
    
    $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $result = $stmt->get_result();
    $bookings = $result->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    
    return $bookings;
}

/**
 * Get booking statistics for guest
 */
function getBookingStats($user_id) {
    global $conn;
    
    $stats = [];
    
    // Get counts by status
    $stmt = $conn->prepare("
        SELECT booking_status, COUNT(*) as count
        FROM bookings 
        WHERE user_id = ?
        GROUP BY booking_status
    ");
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $result = $stmt->get_result();
    
    while ($row = $result->fetch_assoc()) {
        $stats[$row['booking_status']] = $row['count'];
    }
    $stmt->close();
    
    // Initialize missing statuses
    $statuses = ['pending', 'confirmed', 'checked-in', 'completed', 'cancelled'];
    foreach ($statuses as $status) {
        if (!isset($stats[$status])) {
            $stats[$status] = 0;
        }
    }
    
    $stats['total'] = array_sum($stats);
    
    return $stats;
}

/**
 * Cancel booking
 */
function cancelBooking($booking_id, $user_id, $cancellation_reason = '') {
    global $conn;
    
    try {
        // Start transaction
        $conn->begin_transaction();
        
        // Check if booking exists and belongs to user
        $stmt = $conn->prepare("
            SELECT booking_id, booking_status, check_in_date 
            FROM bookings 
            WHERE booking_id = ? AND user_id = ?
        ");
        $stmt->bind_param("ii", $booking_id, $user_id);
        $stmt->execute();
        $result = $stmt->get_result();
        $booking = $result->fetch_assoc();
        $stmt->close();
        
        if (!$booking) {
            throw new Exception("Booking tidak ditemukan.");
        }
        
        // Check if booking can be cancelled
        if ($booking['booking_status'] !== 'pending' && $booking['booking_status'] !== 'confirmed') {
            throw new Exception("Booking dengan status '{$booking['booking_status']}' tidak dapat dibatalkan.");
        }
        
        // Check if check-in date is not too close (e.g., minimum 24 hours before)
        $checkin_time = strtotime($booking['check_in_date']);
        $current_time = time();
        $hours_until_checkin = ($checkin_time - $current_time) / 3600;
        
        if ($hours_until_checkin < 24) {
            throw new Exception("Booking tidak dapat dibatalkan karena check-in kurang dari 24 jam.");
        }
        
        // Update booking status to cancelled
        $stmt = $conn->prepare("
            UPDATE bookings 
            SET booking_status = 'cancelled', 
                cancellation_reason = ?,
                cancelled_at = NOW(),
                updated_at = NOW()
            WHERE booking_id = ?
        ");
        $stmt->bind_param("si", $cancellation_reason, $booking_id);
        
        if (!$stmt->execute()) {
            throw new Exception("Gagal membatalkan booking: " . $stmt->error);
        }
        $stmt->close();
        
        // Log cancellation activity
        $stmt = $conn->prepare("
            INSERT INTO booking_logs (booking_id, action, description, created_by, created_at)
            VALUES (?, 'cancelled', ?, ?, NOW())
        ");
        $log_description = "Booking dibatalkan oleh tamu" . (!empty($cancellation_reason) ? ": " . $cancellation_reason : "");
        $stmt->bind_param("isi", $booking_id, $log_description, $user_id);
        $stmt->execute();
        $stmt->close();
        
        // Commit transaction
        $conn->commit();
        
        return [
            'success' => true,
            'message' => 'Booking berhasil dibatalkan.'
        ];
        
    } catch (Exception $e) {
        // Rollback transaction
        $conn->rollback();
        return [
            'success' => false,
            'error' => $e->getMessage()
        ];
    }
}

/**
 * Get booking logs
 */
function getBookingLogs($booking_id) {
    global $conn;
    
    $stmt = $conn->prepare("
        SELECT bl.*, u.first_name, u.last_name
        FROM booking_logs bl
        LEFT JOIN users u ON bl.created_by = u.user_id
        WHERE bl.booking_id = ?
        ORDER BY bl.created_at DESC
    ");
    $stmt->bind_param("i", $booking_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $logs = $result->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    
    return $logs;
}

// Handle actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['action'])) {
        switch ($_POST['action']) {
            case 'cancel_booking':
                $booking_id = intval($_POST['booking_id'] ?? 0);
                $cancellation_reason = trim($_POST['cancellation_reason'] ?? '');
                
                if ($booking_id > 0) {
                    $result = cancelBooking($booking_id, $_SESSION['user_id'], $cancellation_reason);
                    
                    if ($result['success']) {
                        $success_message = $result['message'];
                    } else {
                        $error_message = $result['error'];
                    }
                } else {
                    $error_message = 'ID booking tidak valid.';
                }
                break;
        }
    }
}

// Get filter from URL
$status_filter = $_GET['status'] ?? '';
$booking_id_filter = intval($_GET['id'] ?? 0);

// Get user ID from session
$user_id = $_SESSION['user_id'];

// Get data
$booking_stats = getBookingStats($user_id);

// If specific booking ID is requested
if ($booking_id_filter > 0) {
    $bookings = getGuestBookings($user_id);
    $selected_booking = null;
    foreach ($bookings as $booking) {
        if ($booking['booking_id'] == $booking_id_filter) {
            $selected_booking = $booking;
            break;
        }
    }
} else {
    $bookings = getGuestBookings($user_id, $status_filter);
    $selected_booking = null;
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Booking Saya - <?php echo APP_NAME; ?></title>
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
        
        .stats-card {
            background: white;
            border-radius: 15px;
            padding: 20px;
            box-shadow: 0 4px 15px rgba(0, 0, 0, 0.1);
            margin-bottom: 20px;
            transition: all 0.3s ease;
            border-left: 5px solid;
            cursor: pointer;
        }
        
        .stats-card:hover {
            transform: translateY(-3px);
            box-shadow: 0 8px 25px rgba(0, 0, 0, 0.15);
        }
        
        .stats-card.total {
            border-left-color: #6c757d;
        }
        
        .stats-card.pending {
            border-left-color: #ffc107;
        }
        
        .stats-card.confirmed {
            border-left-color: #007bff;
        }
        
        .stats-card.checked-in {
            border-left-color: #17a2b8;
        }
        
        .stats-card.completed {
            border-left-color: #28a745;
        }
        
        .stats-card.cancelled {
            border-left-color: #dc3545;
        }
        
        .stats-number {
            font-size: 2rem;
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
        
        .booking-card {
            background: white;
            border-radius: 15px;
            padding: 25px;
            margin-bottom: 20px;
            box-shadow: 0 4px 15px rgba(0, 0, 0, 0.1);
            transition: all 0.3s ease;
            border-left: 5px solid;
        }
        
        .booking-card.pending {
            border-left-color: #ffc107;
        }
        
        .booking-card.confirmed {
            border-left-color: #007bff;
        }
        
        .booking-card.checked-in {
            border-left-color: #17a2b8;
        }
        
        .booking-card.completed {
            border-left-color: #28a745;
        }
        
        .booking-card.cancelled {
            border-left-color: #dc3545;
        }
        
        .booking-card:hover {
            transform: translateY(-3px);
            box-shadow: 0 8px 25px rgba(0, 0, 0, 0.15);
        }
        
        .status-badge {
            padding: 8px 15px;
            border-radius: 25px;
            font-size: 12px;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }
        
        .status-pending {
            background-color: #fff3cd;
            color: #856404;
            border: 1px solid #ffeaa7;
        }
        
        .status-confirmed {
            background-color: #cce5ff;
            color: #004085;
            border: 1px solid #b3d9ff;
        }
        
        .status-checked-in {
            background-color: #d1ecf1;
            color: #0c5460;
            border: 1px solid #bee5eb;
        }
        
        .status-completed {
            background-color: #d4edda;
            color: #155724;
            border: 1px solid #c3e6cb;
        }
        
        .status-cancelled {
            background-color: #f8d7da;
            color: #721c24;
            border: 1px solid #f5c6cb;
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
        
        .btn-danger {
            background: linear-gradient(135deg, #dc3545 0%, #bd2130 100%);
            border: none;
            border-radius: 8px;
        }
        
        .btn-outline-primary {
            border: 2px solid #007bff;
            color: #007bff;
            border-radius: 8px;
            font-weight: 600;
        }
        
        .btn-outline-danger {
            border: 2px solid #dc3545;
            color: #dc3545;
            border-radius: 8px;
            font-weight: 600;
        }
        
        .filter-tabs {
            background: white;
            border-radius: 15px;
            padding: 15px;
            margin-bottom: 20px;
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.1);
        }
        
        .filter-tabs .nav-link {
            border: none;
            border-radius: 10px;
            color: #6c757d;
            font-weight: 600;
            padding: 10px 20px;
            margin-right: 10px;
            transition: all 0.3s ease;
        }
        
        .filter-tabs .nav-link.active {
            background: linear-gradient(135deg, #007bff 0%, #6610f2 100%);
            color: white;
        }
        
        .booking-info {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 15px;
            margin-bottom: 20px;
        }
        
        .info-item {
            background: #f8f9fa;
            padding: 15px;
            border-radius: 10px;
            text-align: center;
        }
        
        .info-label {
            font-size: 0.85rem;
            color: #6c757d;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            margin-bottom: 5px;
        }
        
        .info-value {
            font-size: 1.1rem;
            font-weight: 700;
            color: #212529;
        }
        
        .booking-actions {
            display: flex;
            gap: 10px;
            flex-wrap: wrap;
            justify-content: end;
            margin-top: 20px;
        }
        
        .timeline {
            position: relative;
            padding-left: 30px;
        }
        
        .timeline::before {
            content: '';
            position: absolute;
            left: 15px;
            top: 0;
            bottom: 0;
            width: 2px;
            background: #e9ecef;
        }
        
        .timeline-item {
            position: relative;
            margin-bottom: 20px;
        }
        
        .timeline-item::before {
            content: '';
            position: absolute;
            left: -22px;
            top: 5px;
            width: 12px;
            height: 12px;
            border-radius: 50%;
            background: #007bff;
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
            
            .booking-info {
                grid-template-columns: 1fr;
            }
            
            .booking-actions {
                justify-content: center;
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
                <a href="dashboard.php" class="nav-link">
                    <i class="fas fa-tachometer-alt"></i>
                    Dashboard
                </a>
                <a href="booking.php" class="nav-link">
                    <i class="fas fa-plus-circle"></i>
                    Booking Baru
                </a>
                <a href="mybookings.php" class="nav-link active">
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
                <li class="breadcrumb-item"><a href="dashboard.php">Dashboard</a></li>
                <li class="breadcrumb-item active">Booking Saya</li>
            </ol>
        </nav>

        <!-- Page Header -->
        <div class="page-header" data-aos="fade-down">
            <div class="d-flex justify-content-between align-items-center">
                <div>
                    <h1><i class="fas fa-calendar-check me-3"></i>Booking Saya</h1>
                    <p>Kelola dan lihat semua booking Anda</p>
                </div>
                <div>
                    <a href="booking.php" class="btn btn-light">
                        <i class="fas fa-plus-circle me-2"></i>Booking Baru
                    </a>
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

        <!-- Booking Statistics -->
        <div class="row" data-aos="fade-in">
            <div class="col-lg-2 col-md-4 col-sm-6">
                <div class="stats-card total" onclick="filterBookings('')">
                    <div class="stats-number"><?php echo $booking_stats['total']; ?></div>
                    <div class="stats-label">Total Booking</div>
                </div>
            </div>
            <div class="col-lg-2 col-md-4 col-sm-6">
                <div class="stats-card pending" onclick="filterBookings('pending')">
                    <div class="stats-number"><?php echo $booking_stats['pending']; ?></div>
                    <div class="stats-label">Menunggu</div>
                </div>
            </div>
            <div class="col-lg-2 col-md-4 col-sm-6">
                <div class="stats-card confirmed" onclick="filterBookings('confirmed')">
                    <div class="stats-number"><?php echo $booking_stats['confirmed']; ?></div>
                    <div class="stats-label">Dikonfirmasi</div>
                </div>
            </div>
            <div class="col-lg-2 col-md-4 col-sm-6">
                <div class="stats-card checked-in" onclick="filterBookings('checked-in')">
                    <div class="stats-number"><?php echo $booking_stats['checked-in']; ?></div>
                    <div class="stats-label">Check-in</div>
                </div>
            </div>
            <div class="col-lg-2 col-md-4 col-sm-6">
                <div class="stats-card completed" onclick="filterBookings('completed')">
                    <div class="stats-number"><?php echo $booking_stats['completed']; ?></div>
                    <div class="stats-label">Selesai</div>
                </div>
            </div>
            <div class="col-lg-2 col-md-4 col-sm-6">
                <div class="stats-card cancelled" onclick="filterBookings('cancelled')">
                    <div class="stats-number"><?php echo $booking_stats['cancelled']; ?></div>
                    <div class="stats-label">Dibatalkan</div>
                </div>
            </div>
        </div>

        <!-- Filter Tabs -->
        <div class="filter-tabs" data-aos="fade-in" data-aos-delay="200">
            <ul class="nav nav-pills">
                <li class="nav-item">
                    <a class="nav-link <?php echo empty($status_filter) ? 'active' : ''; ?>" href="?">
                        <i class="fas fa-list me-1"></i>Semua
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link <?php echo $status_filter === 'pending' ? 'active' : ''; ?>" href="?status=pending">
                        <i class="fas fa-clock me-1"></i>Menunggu
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link <?php echo $status_filter === 'confirmed' ? 'active' : ''; ?>" href="?status=confirmed">
                        <i class="fas fa-check me-1"></i>Dikonfirmasi
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link <?php echo $status_filter === 'checked-in' ? 'active' : ''; ?>" href="?status=checked-in">
                        <i class="fas fa-door-open me-1"></i>Check-in
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link <?php echo $status_filter === 'completed' ? 'active' : ''; ?>" href="?status=completed">
                        <i class="fas fa-flag-checkered me-1"></i>Selesai
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link <?php echo $status_filter === 'cancelled' ? 'active' : ''; ?>" href="?status=cancelled">
                        <i class="fas fa-times me-1"></i>Dibatalkan
                    </a>
                </li>
            </ul>
        </div>

        <!-- Booking List -->
        <?php if (empty($bookings)): ?>
            <div class="card" data-aos="fade-in" data-aos-delay="400">
                <div class="card-body text-center py-5">
                    <i class="fas fa-calendar-times fa-4x text-muted mb-4"></i>
                    <h4 class="text-muted">Tidak ada booking</h4>
                    <p class="text-muted">
                        <?php if (!empty($status_filter)): ?>
                            Anda belum memiliki booking dengan status "<?php echo ucfirst($status_filter); ?>".
                        <?php else: ?>
                            Anda belum pernah melakukan booking.
                        <?php endif; ?>
                    </p>
                    <a href="booking.php" class="btn btn-primary">
                        <i class="fas fa-plus-circle me-2"></i>Buat Booking Pertama
                    </a>
                </div>
            </div>
        <?php else: ?>
            <?php foreach ($bookings as $index => $booking): ?>
                <div class="booking-card <?php echo $booking['booking_status']; ?>" data-aos="fade-up" data-aos-delay="<?php echo 300 + ($index * 100); ?>">
                    <div class="d-flex justify-content-between align-items-start mb-3">
                        <div>
                            <h5 class="mb-1">
                                <strong>Booking #<?php echo htmlspecialchars($booking['booking_number']); ?></strong>
                                <span class="status-badge status-<?php echo $booking['booking_status']; ?>">
                                    <?php 
                                    $status_labels = [
                                        'pending' => 'Menunggu',
                                        'confirmed' => 'Dikonfirmasi', 
                                        'checked-in' => 'Check-in',
                                        'completed' => 'Selesai',
                                        'cancelled' => 'Dibatalkan'
                                    ];
                                    echo $status_labels[$booking['booking_status']] ?? ucfirst($booking['booking_status']);
                                    ?>
                                </span>
                            </h5>
                            <small class="text-muted">
                                <i class="fas fa-calendar me-1"></i>
                                Dibuat: <?php echo date('d F Y, H:i', strtotime($booking['created_at'])); ?>
                            </small>
                        </div>
                        <div class="text-end">
                            <h5 class="text-success mb-0">
                                Rp <?php echo number_format($booking['total_amount'], 0, ',', '.'); ?>
                            </h5>
                            <small class="text-muted"><?php echo $booking['nights']; ?> malam</small>
                        </div>
                    </div>
                    
                    <div class="booking-info">
                        <div class="info-item">
                            <div class="info-label">Kamar</div>
                            <div class="info-value">
                                <?php echo htmlspecialchars($booking['room_number']); ?><br>
                                <small class="text-muted"><?php echo htmlspecialchars($booking['type_name']); ?></small>
                            </div>
                        </div>
                        <div class="info-item">
                            <div class="info-label">Kasur</div>
                            <div class="info-value"><?php echo htmlspecialchars($booking['bed_type']); ?></div>
                        </div>
                        <div class="info-item">
                            <div class="info-label">Check-in</div>
                            <div class="info-value"><?php echo date('d/m/Y', strtotime($booking['check_in_date'])); ?></div>
                        </div>
                        <div class="info-item">
                            <div class="info-label">Check-out</div>
                            <div class="info-value"><?php echo date('d/m/Y', strtotime($booking['check_out_date'])); ?></div>
                        </div>
                        <div class="info-item">
                            <div class="info-label">Tamu</div>
                            <div class="info-value"><?php echo $booking['num_guests']; ?> orang</div>
                        </div>
                        <div class="info-item">
                            <div class="info-label">Tarif/Malam</div>
                            <div class="info-value">Rp <?php echo number_format($booking['price_per_night'], 0, ',', '.'); ?></div>
                        </div>
                    </div>
                    
                    <?php if (!empty($booking['special_requests'])): ?>
                        <div class="mt-3">
                            <strong class="text-muted">Permintaan Khusus:</strong>
                            <p class="mb-0"><?php echo htmlspecialchars($booking['special_requests']); ?></p>
                        </div>
                    <?php endif; ?>
                    
                    <?php if (!empty($booking['cancellation_reason'])): ?>
                        <div class="mt-3">
                            <strong class="text-danger">Alasan Pembatalan:</strong>
                            <p class="mb-0 text-muted"><?php echo htmlspecialchars($booking['cancellation_reason']); ?></p>
                        </div>
                    <?php endif; ?>
                    
                    <div class="booking-actions">
                        <button type="button" class="btn btn-outline-primary btn-sm" onclick="viewBookingDetails(<?php echo $booking['booking_id']; ?>)">
                            <i class="fas fa-eye me-1"></i>Detail
                        </button>
                        
                        <?php if ($booking['booking_status'] === 'pending' || $booking['booking_status'] === 'confirmed'): ?>
                            <?php
                            // Check if booking can be cancelled (minimum 24 hours before check-in)
                            $checkin_time = strtotime($booking['check_in_date']);
                            $current_time = time();
                            $hours_until_checkin = ($checkin_time - $current_time) / 3600;
                            ?>
                            
                            <?php if ($hours_until_checkin >= 24): ?>
                                <button type="button" class="btn btn-outline-danger btn-sm" onclick="cancelBooking(<?php echo $booking['booking_id']; ?>, '<?php echo htmlspecialchars($booking['booking_number']); ?>')">
                                    <i class="fas fa-times me-1"></i>Batalkan
                                </button>
                            <?php else: ?>
                                <button type="button" class="btn btn-outline-secondary btn-sm" disabled title="Tidak dapat dibatalkan (kurang dari 24 jam sebelum check-in)">
                                    <i class="fas fa-lock me-1"></i>Tidak dapat dibatalkan
                                </button>
                            <?php endif; ?>
                        <?php endif; ?>
                        
                        <?php if ($booking['booking_status'] === 'completed'): ?>
                            <button type="button" class="btn btn-outline-success btn-sm">
                                <i class="fas fa-star me-1"></i>Beri Review
                            </button>
                        <?php endif; ?>
                        
                        <button type="button" class="btn btn-outline-info btn-sm">
                            <i class="fas fa-print me-1"></i>Cetak
                        </button>
                    </div>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>

    <!-- Cancel Booking Modal -->
    <div class="modal fade" id="cancelBookingModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">
                        <i class="fas fa-exclamation-triangle text-warning me-2"></i>
                        Batalkan Booking
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <form method="POST" id="cancelBookingForm">
                    <div class="modal-body">
                        <input type="hidden" name="action" value="cancel_booking">
                        <input type="hidden" name="booking_id" id="cancelBookingId">
                        
                        <div class="alert alert-warning">
                            <i class="fas fa-info-circle me-2"></i>
                            Anda akan membatalkan booking <strong id="cancelBookingNumber"></strong>. 
                            Tindakan ini tidak dapat dibatalkan.
                        </div>
                        
                        <div class="mb-3">
                            <label for="cancellation_reason" class="form-label">Alasan Pembatalan (Opsional)</label>
                            <textarea class="form-control" id="cancellation_reason" name="cancellation_reason" rows="3" 
                                      placeholder="Masukkan alasan pembatalan booking..."></textarea>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">
                            <i class="fas fa-times me-1"></i>Batal
                        </button>
                        <button type="submit" class="btn btn-danger">
                            <i class="fas fa-check me-1"></i>Ya, Batalkan Booking
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Booking Details Modal -->
    <div class="modal fade" id="bookingDetailsModal" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">
                        <i class="fas fa-info-circle me-2"></i>
                        Detail Booking
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body" id="bookingDetailsContent">
                    <!-- Content will be loaded via AJAX -->
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">
                        <i class="fas fa-times me-1"></i>Tutup
                    </button>
                </div>
            </div>
        </div>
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

        // Filter bookings by status
        function filterBookings(status) {
            const url = status ? `?status=${status}` : '?';
            window.location.href = url;
        }

        // Cancel booking
        function cancelBooking(bookingId, bookingNumber) {
            document.getElementById('cancelBookingId').value = bookingId;
            document.getElementById('cancelBookingNumber').textContent = bookingNumber;
            document.getElementById('cancellation_reason').value = '';
            
            const modal = new bootstrap.Modal(document.getElementById('cancelBookingModal'));
            modal.show();
        }

        // View booking details
        function viewBookingDetails(bookingId) {
            const modal = new bootstrap.Modal(document.getElementById('bookingDetailsModal'));
            const content = document.getElementById('bookingDetailsContent');
            
            // Show loading
            content.innerHTML = `
                <div class="text-center py-4">
                    <div class="spinner-border text-primary" role="status">
                        <span class="visually-hidden">Loading...</span>
                    </div>
                    <p class="mt-3">Memuat detail booking...</p>
                </div>
            `;
            
            modal.show();
            
            // Load booking details (you can implement AJAX here)
            setTimeout(() => {
                content.innerHTML = `
                    <div class="alert alert-info">
                        <i class="fas fa-info-circle me-2"></i>
                        Detail lengkap booking akan ditampilkan di sini. 
                        Fitur ini dapat dikembangkan lebih lanjut dengan AJAX.
                    </div>
                `;
            }, 1000);
        }

        // Auto-hide alerts after 5 seconds
        setTimeout(function() {
            const alerts = document.querySelectorAll('.alert');
            alerts.forEach(function(alert) {
                const bsAlert = new bootstrap.Alert(alert);
                bsAlert.close();
            });
        }, 5000);

        // Confirm cancellation form submission
        document.getElementById('cancelBookingForm').addEventListener('submit', function(e) {
            if (!confirm('Apakah Anda yakin ingin membatalkan booking ini?')) {
                e.preventDefault();
                return false;
            }
        });

        // Add animation to stats cards
        document.querySelectorAll('.stats-card').forEach(function(card) {
            card.addEventListener('mouseenter', function() {
                this.style.transform = 'translateY(-5px) scale(1.02)';
            });
            
            card.addEventListener('mouseleave', function() {
                this.style.transform = 'translateY(-3px) scale(1)';
            });
        });

        // Add smooth scrolling for better UX
        document.querySelectorAll('a[href^="#"]').forEach(anchor => {
            anchor.addEventListener('click', function (e) {
                e.preventDefault();
                const target = document.querySelector(this.getAttribute('href'));
                if (target) {
                    target.scrollIntoView({
                        behavior: 'smooth',
                        block: 'start'
                    });
                }
            });
        });

        // Add keyboard shortcuts
        document.addEventListener('keydown', function(e) {
            // Ctrl/Cmd + N for new booking
            if ((e.ctrlKey || e.metaKey) && e.key === 'n') {
                e.preventDefault();
                window.location.href = 'booking.php';
            }
            
            // Escape to close modals
            if (e.key === 'Escape') {
                const modals = document.querySelectorAll('.modal.show');
                modals.forEach(modal => {
                    const modalInstance = bootstrap.Modal.getInstance(modal);
                    if (modalInstance) {
                        modalInstance.hide();
                    }
                });
            }
        });
    </script>
</body>
</html>
