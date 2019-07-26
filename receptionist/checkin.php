<?php
/**
 * ============================================================================
 * HOTEL RESERVATION SYSTEM - RECEPTIONIST CHECK-IN
 * ============================================================================
 * Version: 1.0
 * Date: 2019-07-26
 * Description: Guest check-in process management
 * ============================================================================
 */

// Include configuration
require_once '../config.php';

// Check if user is logged in and has receptionist role
require_auth('receptionist');

// Initialize variables
$error_message = '';
$success_message = '';
$booking_info = null;
$search_performed = false;

/**
 * Search booking by booking number
 */
function searchBooking($booking_number) {
    global $conn;
    
    $stmt = $conn->prepare("
        SELECT b.*, u.first_name, u.last_name, u.email, u.phone,
               r.room_number, r.price_per_night, rt.type_name, rt.max_guests
        FROM bookings b
        JOIN users u ON b.user_id = u.user_id
        JOIN rooms r ON b.room_id = r.room_id
        JOIN room_types rt ON r.type_id = rt.type_id
        WHERE b.booking_number = ?
    ");
    $stmt->bind_param("s", $booking_number);
    $stmt->execute();
    $result = $stmt->get_result();
    $booking = $result->fetch_assoc();
    $stmt->close();
    
    return $booking;
}

/**
 * Process check-in
 */
function processCheckin($booking_id, $actual_checkin_date, $special_requests = '') {
    global $conn;
    
    // Start transaction
    $conn->begin_transaction();
    
    try {
        // Update booking status to checked-in
        $stmt = $conn->prepare("
            UPDATE bookings 
            SET booking_status = 'checked-in', 
                actual_check_in = ?, 
                special_requests = ?,
                updated_at = NOW()
            WHERE booking_id = ?
        ");
        $stmt->bind_param("ssi", $actual_checkin_date, $special_requests, $booking_id);
        
        if (!$stmt->execute()) {
            throw new Exception('Gagal mengupdate status booking: ' . $stmt->error);
        }
        $stmt->close();
        
        // Get room_id from booking
        $room_stmt = $conn->prepare("SELECT room_id FROM bookings WHERE booking_id = ?");
        $room_stmt->bind_param("i", $booking_id);
        $room_stmt->execute();
        $room_result = $room_stmt->get_result();
        $room_data = $room_result->fetch_assoc();
        $room_stmt->close();
        
        if (!$room_data) {
            throw new Exception('Room data tidak ditemukan');
        }
        
        // Update room status to occupied
        $room_update_stmt = $conn->prepare("
            UPDATE rooms 
            SET status = 'occupied', 
                updated_at = NOW()
            WHERE room_id = ?
        ");
        $room_update_stmt->bind_param("i", $room_data['room_id']);
        
        if (!$room_update_stmt->execute()) {
            throw new Exception('Gagal mengupdate status kamar: ' . $room_update_stmt->error);
        }
        $room_update_stmt->close();
        
        // Log activity
        log_activity('checkin', "Guest checked-in for booking ID: $booking_id", 'bookings', $booking_id);
        
        // Commit transaction
        $conn->commit();
        
        return ['success' => true, 'message' => 'Check-in berhasil! Tamu telah terdaftar.'];
        
    } catch (Exception $e) {
        // Rollback transaction
        $conn->rollback();
        return ['success' => false, 'message' => $e->getMessage()];
    }
}

/**
 * Get today's check-ins for quick reference
 */
function getTodayCheckins() {
    global $conn;
    
    $stmt = $conn->prepare("
        SELECT b.booking_number, b.actual_check_in, u.first_name, u.last_name, r.room_number
        FROM bookings b
        JOIN users u ON b.user_id = u.user_id
        JOIN rooms r ON b.room_id = r.room_id
        WHERE DATE(b.actual_check_in) = CURDATE()
        AND b.booking_status = 'checked-in'
        ORDER BY b.actual_check_in DESC
        LIMIT 10
    ");
    $stmt->execute();
    $result = $stmt->get_result();
    $checkins = $result->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    
    return $checkins;
}

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    
    // Verify CSRF token
    if (!verify_csrf_token($_POST['csrf_token'] ?? '')) {
        $error_message = 'Invalid security token. Please try again.';
    } else {
        switch ($action) {
            case 'search':
                $booking_number = sanitize_input($_POST['booking_number']);
                
                if (empty($booking_number)) {
                    $error_message = 'Nomor booking harus diisi.';
                } else {
                    $booking_info = searchBooking($booking_number);
                    $search_performed = true;
                    
                    if (!$booking_info) {
                        $error_message = 'Booking dengan nomor tersebut tidak ditemukan.';
                    } elseif ($booking_info['booking_status'] === 'checked-in') {
                        $error_message = 'Tamu sudah melakukan check-in sebelumnya.';
                    } elseif ($booking_info['booking_status'] === 'checked-out') {
                        $error_message = 'Booking sudah selesai (checked-out).';
                    } elseif ($booking_info['booking_status'] === 'cancelled') {
                        $error_message = 'Booking telah dibatalkan.';
                    } elseif ($booking_info['booking_status'] !== 'confirmed') {
                        $error_message = 'Booking belum dikonfirmasi. Status: ' . ucfirst($booking_info['booking_status']);
                    }
                }
                break;
                
            case 'checkin':
                $booking_id = (int)$_POST['booking_id'];
                $guest_name = sanitize_input($_POST['guest_name']);
                $checkin_date = sanitize_input($_POST['checkin_date']);
                $checkin_time = sanitize_input($_POST['checkin_time']);
                $special_requests = sanitize_input($_POST['special_requests'] ?? '');
                
                // Validate input
                if ($booking_id <= 0) {
                    $error_message = 'ID booking tidak valid.';
                } elseif (empty($guest_name)) {
                    $error_message = 'Nama tamu harus diisi.';
                } elseif (empty($checkin_date) || empty($checkin_time)) {
                    $error_message = 'Tanggal dan waktu check-in harus diisi.';
                } else {
                    // Combine date and time
                    $actual_checkin_date = $checkin_date . ' ' . $checkin_time;
                    
                    // Validate date format
                    if (!DateTime::createFromFormat('Y-m-d H:i', $actual_checkin_date)) {
                        $error_message = 'Format tanggal atau waktu tidak valid.';
                    } else {
                        // Get booking info again to verify
                        $booking_info = searchBooking($_POST['original_booking_number']);
                        
                        if (!$booking_info || $booking_info['booking_id'] != $booking_id) {
                            $error_message = 'Data booking tidak valid.';
                        } elseif ($booking_info['booking_status'] !== 'confirmed') {
                            $error_message = 'Booking tidak dapat di-check-in. Status: ' . ucfirst($booking_info['booking_status']);
                        } else {
                            // Verify guest name matches
                            $full_name = $booking_info['first_name'] . ' ' . $booking_info['last_name'];
                            if (strtolower(trim($guest_name)) !== strtolower(trim($full_name))) {
                                $error_message = 'Nama tamu tidak sesuai dengan data booking.';
                            } else {
                                // Process check-in
                                $result = processCheckin($booking_id, $actual_checkin_date, $special_requests);
                                
                                if ($result['success']) {
                                    $success_message = $result['message'];
                                    $booking_info = null; // Clear booking info after successful check-in
                                    $search_performed = false;
                                } else {
                                    $error_message = $result['message'];
                                }
                            }
                        }
                    }
                }
                break;
        }
    }
}

// Get today's check-ins for display
$today_checkins = getTodayCheckins();
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Check-in Tamu - <?php echo APP_NAME; ?></title>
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
        
        .form-control, .form-select {
            border-radius: 8px;
            border: 2px solid #e9ecef;
            transition: all 0.3s ease;
            padding: 12px 15px;
        }
        
        .form-control:focus, .form-select:focus {
            border-color: #28a745;
            box-shadow: 0 0 0 0.2rem rgba(40, 167, 69, 0.25);
        }
        
        .btn-primary {
            background: linear-gradient(135deg, #007bff 0%, #0056b3 100%);
            border: none;
            border-radius: 8px;
            font-weight: 600;
            padding: 12px 25px;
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
            font-weight: 600;
            padding: 12px 25px;
        }
        
        .btn-secondary {
            background: linear-gradient(135deg, #6c757d 0%, #545b62 100%);
            border: none;
            border-radius: 8px;
            font-weight: 600;
            padding: 12px 25px;
        }
        
        .alert {
            border-radius: 10px;
            border: none;
            margin-bottom: 20px;
        }
        
        .booking-info {
            background: linear-gradient(135deg, #e3f2fd 0%, #f3e5f5 100%);
            border-radius: 15px;
            padding: 25px;
            margin-bottom: 20px;
            border-left: 5px solid #2196f3;
        }
        
        .info-item {
            margin-bottom: 10px;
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
        
        .status-checked-in {
            background-color: #cce5ff;
            color: #004085;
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
        
        .search-section {
            background: white;
            border-radius: 15px;
            padding: 25px;
            margin-bottom: 30px;
            box-shadow: 0 4px 15px rgba(0, 0, 0, 0.1);
        }
        
        .checkin-form {
            background: white;
            border-radius: 15px;
            padding: 25px;
            box-shadow: 0 4px 15px rgba(0, 0, 0, 0.1);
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
        
        .step-indicator {
            display: flex;
            justify-content: center;
            margin-bottom: 30px;
        }
        
        .step {
            display: flex;
            align-items: center;
            margin: 0 15px;
        }
        
        .step-circle {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: bold;
            margin-right: 10px;
        }
        
        .step.active .step-circle {
            background: #28a745;
            color: white;
        }
        
        .step.completed .step-circle {
            background: #007bff;
            color: white;
        }
        
        .step.inactive .step-circle {
            background: #e9ecef;
            color: #6c757d;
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
                <a href="availability.php" class="nav-link">
                    <i class="fas fa-calendar-alt"></i>
                    Ketersediaan
                </a>
                <a href="checkin.php" class="nav-link active">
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
                <li class="breadcrumb-item active">Check-in Tamu</li>
            </ol>
        </nav>

        <!-- Page Header -->
        <div class="page-header" data-aos="fade-down">
            <div class="d-flex justify-content-between align-items-center">
                <div>
                    <h1><i class="fas fa-sign-in-alt me-3"></i>Check-in Tamu</h1>
                    <p>Proses registrasi kedatangan tamu hotel</p>
                </div>
                <div>
                    <i class="fas fa-clipboard-check fa-3x opacity-50"></i>
                </div>
            </div>
        </div>

        <!-- Step Indicator -->
        <div class="step-indicator" data-aos="fade-up">
            <div class="step <?php echo !$search_performed ? 'active' : ($booking_info ? 'completed' : 'inactive'); ?>">
                <div class="step-circle">1</div>
                <span>Cari Booking</span>
            </div>
            <div class="step <?php echo ($search_performed && $booking_info && empty($error_message)) ? 'active' : 'inactive'; ?>">
                <div class="step-circle">2</div>
                <span>Verifikasi & Check-in</span>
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
                <!-- Search Booking Section -->
                <?php if (!$booking_info || !empty($error_message)): ?>
                <div class="search-section" data-aos="fade-up">
                    <h4 class="mb-4">
                        <i class="fas fa-search me-2 text-primary"></i>
                        Cari Data Booking
                    </h4>
                    
                    <form method="POST" action="">
                        <input type="hidden" name="action" value="search">
                        <input type="hidden" name="csrf_token" value="<?php echo generate_csrf_token(); ?>">
                        
                        <div class="row g-3">
                            <div class="col-md-8">
                                <label for="booking_number" class="form-label">Nomor Booking *</label>
                                <input type="text" class="form-control" id="booking_number" name="booking_number" 
                                       placeholder="Masukkan nomor booking (contoh: BK202508100001)" required>
                                <small class="form-text text-muted">Masukkan nomor booking yang valid</small>
                            </div>
                            <div class="col-md-4 d-flex align-items-end">
                                <button type="submit" class="btn btn-primary w-100">
                                    <i class="fas fa-search me-2"></i>Cari Booking
                                </button>
                            </div>
                        </div>
                    </form>
                </div>
                <?php endif; ?>

                <!-- Booking Information & Check-in Form -->
                <?php if ($booking_info && empty($error_message)): ?>
                <div class="booking-info" data-aos="fade-up">
                    <h4 class="mb-4">
                        <i class="fas fa-info-circle me-2 text-primary"></i>
                        Informasi Booking
                    </h4>
                    
                    <div class="row">
                        <div class="col-md-6">
                            <div class="info-item">
                                <span class="info-label">Nomor Booking:</span>
                                <span class="info-value"><strong><?php echo htmlspecialchars($booking_info['booking_number']); ?></strong></span>
                            </div>
                            <div class="info-item">
                                <span class="info-label">Nama Tamu:</span>
                                <span class="info-value"><?php echo htmlspecialchars($booking_info['first_name'] . ' ' . $booking_info['last_name']); ?></span>
                            </div>
                            <div class="info-item">
                                <span class="info-label">Email:</span>
                                <span class="info-value"><?php echo htmlspecialchars($booking_info['email']); ?></span>
                            </div>
                            <div class="info-item">
                                <span class="info-label">Telepon:</span>
                                <span class="info-value"><?php echo htmlspecialchars($booking_info['phone'] ?: '-'); ?></span>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="info-item">
                                <span class="info-label">Kamar:</span>
                                <span class="info-value"><strong><?php echo htmlspecialchars($booking_info['room_number']); ?></strong> - <?php echo htmlspecialchars($booking_info['room_type']); ?></span>
                            </div>
                            <div class="info-item">
                                <span class="info-label">Tipe Kasur:</span>
                                <span class="info-value"><?php echo htmlspecialchars($booking_info['bed_type']); ?></span>
                            </div>
                            <div class="info-item">
                                <span class="info-label">Kapasitas:</span>
                                <span class="info-value"><?php echo $booking_info['max_occupancy']; ?> orang</span>
                            </div>
                            <div class="info-item">
                                <span class="info-label">Check-in:</span>
                                <span class="info-value"><?php echo date('d/m/Y', strtotime($booking_info['check_in_date'])); ?></span>
                            </div>
                            <div class="info-item">
                                <span class="info-label">Check-out:</span>
                                <span class="info-value"><?php echo date('d/m/Y', strtotime($booking_info['check_out_date'])); ?></span>
                            </div>
                            <div class="info-item">
                                <span class="info-label">Status:</span>
                                <span class="status-badge status-confirmed"><?php echo ucfirst($booking_info['booking_status']); ?></span>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="checkin-form" data-aos="fade-up" data-aos-delay="200">
                    <h4 class="mb-4">
                        <i class="fas fa-clipboard-check me-2 text-success"></i>
                        Form Check-in
                    </h4>
                    
                    <form method="POST" action="">
                        <input type="hidden" name="action" value="checkin">
                        <input type="hidden" name="booking_id" value="<?php echo $booking_info['booking_id']; ?>">
                        <input type="hidden" name="original_booking_number" value="<?php echo htmlspecialchars($booking_info['booking_number']); ?>">
                        <input type="hidden" name="csrf_token" value="<?php echo generate_csrf_token(); ?>">
                        
                        <div class="row g-3">
                            <div class="col-md-6">
                                <label for="guest_name" class="form-label">Nama Tamu (untuk verifikasi) *</label>
                                <input type="text" class="form-control" id="guest_name" name="guest_name" 
                                       value="<?php echo htmlspecialchars($booking_info['first_name'] . ' ' . $booking_info['last_name']); ?>" 
                                       required readonly>
                                <small class="form-text text-muted">Nama harus sesuai dengan data booking</small>
                            </div>
                            
                            <div class="col-md-3">
                                <label for="checkin_date" class="form-label">Tanggal Check-in *</label>
                                <input type="date" class="form-control" id="checkin_date" name="checkin_date" 
                                       value="<?php echo date('Y-m-d'); ?>" required>
                            </div>
                            
                            <div class="col-md-3">
                                <label for="checkin_time" class="form-label">Waktu Check-in *</label>
                                <input type="time" class="form-control" id="checkin_time" name="checkin_time" 
                                       value="<?php echo date('H:i'); ?>" required>
                            </div>
                            
                            <div class="col-12">
                                <label for="special_requests" class="form-label">Permintaan Khusus (opsional)</label>
                                <textarea class="form-control" id="special_requests" name="special_requests" 
                                          rows="3" placeholder="Masukkan permintaan khusus tamu (contoh: kamar non-smoking, lantai tinggi, dll.)"></textarea>
                            </div>
                            
                            <div class="col-12">
                                <div class="d-flex gap-3">
                                    <button type="submit" class="btn btn-success">
                                        <i class="fas fa-check me-2"></i>Proses Check-in
                                    </button>
                                    <a href="checkin.php" class="btn btn-secondary">
                                        <i class="fas fa-times me-2"></i>Batal
                                    </a>
                                </div>
                            </div>
                        </div>
                    </form>
                </div>
                <?php endif; ?>
            </div>

            <!-- Today's Check-ins Sidebar -->
            <div class="col-lg-4">
                <div class="card" data-aos="fade-left">
                    <div class="card-header">
                        <h5 class="mb-0">
                            <i class="fas fa-clock me-2"></i>Check-in Hari Ini
                            <span class="badge bg-light text-dark ms-2"><?php echo count($today_checkins); ?></span>
                        </h5>
                    </div>
                    <div class="card-body p-0">
                        <?php if (empty($today_checkins)): ?>
                            <div class="text-center py-4">
                                <i class="fas fa-calendar-day fa-3x text-muted mb-3"></i>
                                <p class="text-muted">Belum ada check-in hari ini.</p>
                            </div>
                        <?php else: ?>
                            <div class="table-responsive">
                                <table class="table table-sm mb-0">
                                    <thead>
                                        <tr>
                                            <th>Waktu</th>
                                            <th>Tamu</th>
                                            <th>Kamar</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($today_checkins as $checkin): ?>
                                            <tr>
                                                <td>
                                                    <small><?php echo date('H:i', strtotime($checkin['actual_check_in'])); ?></small>
                                                </td>
                                                <td>
                                                    <small>
                                                        <strong><?php echo htmlspecialchars($checkin['first_name'] . ' ' . $checkin['last_name']); ?></strong><br>
                                                        <span class="text-muted"><?php echo htmlspecialchars($checkin['booking_number']); ?></span>
                                                    </small>
                                                </td>
                                                <td>
                                                    <span class="badge bg-success"><?php echo htmlspecialchars($checkin['room_number']); ?></span>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- Quick Guide -->
                <div class="card" data-aos="fade-left" data-aos-delay="200">
                    <div class="card-header">
                        <h5 class="mb-0">
                            <i class="fas fa-question-circle me-2"></i>Panduan Check-in
                        </h5>
                    </div>
                    <div class="card-body">
                        <ol class="list-unstyled">
                            <li class="mb-2">
                                <i class="fas fa-search text-primary me-2"></i>
                                <small>Masukkan nomor booking untuk mencari data reservasi</small>
                            </li>
                            <li class="mb-2">
                                <i class="fas fa-eye text-info me-2"></i>
                                <small>Verifikasi data tamu dan informasi booking</small>
                            </li>
                            <li class="mb-2">
                                <i class="fas fa-clipboard-check text-success me-2"></i>
                                <small>Isi form check-in dengan tanggal dan waktu aktual</small>
                            </li>
                            <li class="mb-2">
                                <i class="fas fa-check text-warning me-2"></i>
                                <small>Proses check-in untuk mengubah status booking</small>
                            </li>
                        </ol>
                        
                        <hr>
                        
                        <h6 class="text-muted mb-2">Status Booking yang Valid:</h6>
                        <ul class="list-unstyled">
                            <li><span class="status-badge status-confirmed">Confirmed</span> - Siap check-in</li>
                        </ul>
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
            const forms = document.querySelectorAll('form');
            forms.forEach(function(form) {
                form.addEventListener('submit', function(event) {
                    if (!form.checkValidity()) {
                        event.preventDefault();
                        event.stopPropagation();
                    }
                    form.classList.add('was-validated');
                });
            });
        });

        // Booking number formatting
        document.getElementById('booking_number')?.addEventListener('input', function() {
            this.value = this.value.toUpperCase();
        });

        // Set minimum date for check-in (today)
        document.getElementById('checkin_date')?.setAttribute('min', new Date().toISOString().split('T')[0]);

        // Auto-focus on booking number input
        document.getElementById('booking_number')?.focus();

        // Confirmation for check-in process
        document.querySelector('form[action=""]')?.addEventListener('submit', function(e) {
            if (this.querySelector('input[name="action"]').value === 'checkin') {
                if (!confirm('Apakah Anda yakin ingin memproses check-in untuk tamu ini?')) {
                    e.preventDefault();
                }
            }
        });
    </script>
</body>
</html>
