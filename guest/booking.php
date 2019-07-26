<?php
/**
 * ============================================================================
 * HOTEL RESERVATION SYSTEM - GUEST BOOKING
 * ============================================================================
 * Version: 1.0
 * Date: 2019-07-26
 * Description: Room booking form for guest users
 * ============================================================================
 */

// Include configuration
require_once '../config.php';

// Check if user is logged in and has guest role
require_auth('guest');

// Initialize variables
$error_message = '';
$success_message = '';
$booking_number = '';

/**
 * Get available room types
 */
function getAvailableRoomTypes() {
    global $conn;
    
    $stmt = $conn->prepare("
        SELECT DISTINCT rt.type_name, rt.base_price as price_per_night, rt.max_guests as max_occupancy, 
               rt.description, rt.bed_type,
               COUNT(r.room_id) as total_rooms,
               MIN(rt.base_price) as min_price,
               MAX(rt.base_price) as max_price
        FROM room_types rt 
        JOIN rooms r ON rt.type_id = r.type_id
        WHERE r.status = 'available' AND rt.is_active = 1
        GROUP BY rt.type_id, rt.type_name, rt.base_price, rt.max_guests, rt.description, rt.bed_type
        ORDER BY rt.type_name, rt.base_price
    ");
    $stmt->execute();
    $result = $stmt->get_result();
    $room_types = $result->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    
    return $room_types;
}

/**
 * Check room availability for specific dates
 */
function checkRoomAvailability($type_name, $check_in, $check_out, $guests) {
    global $conn;
    
    // Get all rooms of this type that can accommodate the guests
    $stmt = $conn->prepare("
        SELECT r.room_id, r.room_number, r.floor, rt.base_price as price_per_night, rt.max_guests as max_occupancy
        FROM rooms r
        JOIN room_types rt ON r.type_id = rt.type_id
        WHERE rt.type_name = ? AND rt.max_guests >= ? AND r.status = 'available'
    ");
    $stmt->bind_param("si", $type_name, $guests);
    $stmt->execute();
    $result = $stmt->get_result();
    $available_rooms = $result->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    
    if (empty($available_rooms)) {
        return [];
    }
    
    // Check which rooms are not booked during the requested period
    $room_ids = array_column($available_rooms, 'room_id');
    $placeholders = str_repeat('?,', count($room_ids) - 1) . '?';
    
    $stmt = $conn->prepare("
        SELECT DISTINCT room_id
        FROM bookings 
        WHERE room_id IN ($placeholders)
        AND booking_status IN ('confirmed', 'checked-in', 'pending')
        AND (
            (check_in_date <= ? AND check_out_date > ?) OR
            (check_in_date < ? AND check_out_date >= ?) OR
            (check_in_date >= ? AND check_out_date <= ?)
        )
    ");
    
    $params = array_merge($room_ids, [$check_in, $check_in, $check_out, $check_out, $check_in, $check_out]);
    $types = str_repeat('i', count($room_ids)) . 'ssssss';
    $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $result = $stmt->get_result();
    $booked_room_ids = array_column($result->fetch_all(MYSQLI_ASSOC), 'room_id');
    $stmt->close();
    
    // Filter out booked rooms
    $available_rooms = array_filter($available_rooms, function($room) use ($booked_room_ids) {
        return !in_array($room['room_id'], $booked_room_ids);
    });
    
    return array_values($available_rooms);
}

/**
 * Generate unique booking number
 */
function generateBookingNumber() {
    return 'BK' . date('Ymd') . sprintf('%04d', rand(1000, 9999));
}

/**
 * Calculate total amount
 */
function calculateTotalAmount($price_per_night, $check_in, $check_out) {
    $checkin_date = new DateTime($check_in);
    $checkout_date = new DateTime($check_out);
    $nights = $checkin_date->diff($checkout_date)->days;
    
    return $price_per_night * $nights;
}

/**
 * Create booking
 */
function createBooking($user_id, $room_id, $check_in, $check_out, $guests, $special_requests = '') {
    global $conn;
    
    try {
        // Start transaction
        $conn->begin_transaction();
        
        // Get room details
        $stmt = $conn->prepare("
            SELECT rt.base_price as price_per_night
            FROM rooms r 
            JOIN room_types rt ON r.type_id = rt.type_id 
            WHERE r.room_id = ?
        ");
        $stmt->bind_param("i", $room_id);
        $stmt->execute();
        $result = $stmt->get_result();
        $room = $result->fetch_assoc();
        $stmt->close();
        
        if (!$room) {
            throw new Exception("Kamar tidak ditemukan.");
        }
        
        // Generate booking reference
        $booking_reference = generateBookingNumber();
        
        // Check if booking reference already exists
        $stmt = $conn->prepare("SELECT booking_id FROM bookings WHERE booking_reference = ?");
        $stmt->bind_param("s", $booking_reference);
        $stmt->execute();
        $result = $stmt->get_result();
        
        // Generate new reference if exists
        while ($result->num_rows > 0) {
            $booking_reference = generateBookingNumber();
            $stmt->bind_param("s", $booking_reference);
            $stmt->execute();
            $result = $stmt->get_result();
        }
        $stmt->close();
        
        // Calculate total amount
        $total_amount = calculateTotalAmount($room['price_per_night'], $check_in, $check_out);
        
        // Insert booking
        $stmt = $conn->prepare("
            INSERT INTO bookings (
                user_id, room_id, booking_reference, check_in_date, check_out_date,
                num_guests, booking_status, total_amount, special_requests,
                created_at, updated_at
            ) VALUES (?, ?, ?, ?, ?, ?, 'pending', ?, ?, NOW(), NOW())
        ");
        
        $stmt->bind_param("iissiiss", 
            $user_id, $room_id, $booking_reference, $check_in, $check_out,
            $guests, $total_amount, $special_requests
        );
        
        if (!$stmt->execute()) {
            throw new Exception("Gagal membuat booking: " . $stmt->error);
        }
        
        $booking_id = $conn->insert_id;
        $stmt->close();
        
        // Log activity
        log_activity('create', "Created booking: $booking_reference", 'bookings', $booking_id);
        
        // Commit transaction
        $conn->commit();
        
        return [
            'success' => true,
            'booking_reference' => $booking_reference,
            'booking_id' => $booking_id,
            'total_amount' => $total_amount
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

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $type_name = trim($_POST['type_name'] ?? '');
    $check_in = trim($_POST['check_in'] ?? '');
    $check_out = trim($_POST['check_out'] ?? '');
    $guests = intval($_POST['guests'] ?? 1);
    $special_requests = trim($_POST['special_requests'] ?? '');
    $selected_room_id = intval($_POST['selected_room'] ?? 0);
    
    // Validation
    if (empty($type_name) || empty($check_in) || empty($check_out)) {
        $error_message = 'Semua field wajib diisi.';
    } elseif ($guests < 1 || $guests > 10) {
        $error_message = 'Jumlah tamu harus antara 1-10 orang.';
    } elseif (strtotime($check_in) <= time()) {
        $error_message = 'Tanggal check-in harus setelah hari ini.';
    } elseif (strtotime($check_out) <= strtotime($check_in)) {
        $error_message = 'Tanggal check-out harus setelah tanggal check-in.';
    } elseif (!$selected_room_id) {
        $error_message = 'Silakan pilih kamar yang tersedia.';
    } else {
        // Double-check room availability
        $available_rooms = checkRoomAvailability($type_name, $check_in, $check_out, $guests);
        $selected_room = null;
        
        foreach ($available_rooms as $room) {
            if ($room['room_id'] == $selected_room_id) {
                $selected_room = $room;
                break;
            }
        }
        
        if (!$selected_room) {
            $error_message = 'Kamar yang dipilih tidak tersedia untuk tanggal tersebut.';
        } else {
            // Create booking
            $result = createBooking($_SESSION['user_id'], $selected_room_id, $check_in, $check_out, $guests, $special_requests);
            
            if ($result['success']) {
                $success_message = 'Booking berhasil dibuat dengan nomor: ' . $result['booking_reference'];
                $booking_number = $result['booking_reference'];
                
                // Clear form data
                $type_name = $check_in = $check_out = $special_requests = '';
                $guests = 1;
                $selected_room_id = 0;
            } else {
                $error_message = $result['error'];
            }
        }
    }
}

// Get available room types for form
$room_types = getAvailableRoomTypes();

// Handle AJAX requests for room availability
if (isset($_GET['action']) && $_GET['action'] === 'check_availability') {
    header('Content-Type: application/json');
    
    $type_name = $_GET['type_name'] ?? '';
    $check_in = $_GET['check_in'] ?? '';
    $check_out = $_GET['check_out'] ?? '';
    $guests = intval($_GET['guests'] ?? 1);
    
    if ($type_name && $check_in && $check_out && $guests) {
        $available_rooms = checkRoomAvailability($type_name, $check_in, $check_out, $guests);
        echo json_encode([
            'success' => true,
            'rooms' => $available_rooms,
            'count' => count($available_rooms)
        ]);
    } else {
        echo json_encode([
            'success' => false,
            'error' => 'Parameter tidak lengkap'
        ]);
    }
    exit;
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Booking Kamar - <?php echo APP_NAME; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/aos@2.3.4/dist/aos.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/flatpickr/dist/flatpickr.min.css" rel="stylesheet">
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
        
        .form-control, .form-select {
            border-radius: 10px;
            border: 2px solid #e9ecef;
            padding: 12px 15px;
            transition: all 0.3s ease;
        }
        
        .form-control:focus, .form-select:focus {
            border-color: #007bff;
            box-shadow: 0 0 0 0.25rem rgba(0, 123, 255, 0.25);
        }
        
        .btn-primary {
            background: linear-gradient(135deg, #007bff 0%, #0056b3 100%);
            border: none;
            border-radius: 10px;
            font-weight: 600;
            padding: 12px 25px;
            transition: all 0.3s ease;
        }
        
        .btn-primary:hover {
            transform: translateY(-2px);
            box-shadow: 0 6px 20px rgba(0, 123, 255, 0.4);
        }
        
        .btn-success {
            background: linear-gradient(135deg, #28a745 0%, #20c997 100%);
            border: none;
            border-radius: 10px;
        }
        
        .btn-warning {
            background: linear-gradient(135deg, #ffc107 0%, #e0a800 100%);
            border: none;
            border-radius: 10px;
            color: #333;
        }
        
        .btn-outline-primary {
            border: 2px solid #007bff;
            color: #007bff;
            border-radius: 10px;
            font-weight: 600;
            transition: all 0.3s ease;
        }
        
        .btn-outline-primary:hover {
            background: #007bff;
            color: white;
            transform: translateY(-2px);
        }
        
        .room-type-card {
            background: white;
            border: 2px solid #e9ecef;
            border-radius: 15px;
            padding: 20px;
            margin-bottom: 15px;
            transition: all 0.3s ease;
            cursor: pointer;
        }
        
        .room-type-card:hover {
            border-color: #007bff;
            transform: translateY(-3px);
            box-shadow: 0 6px 20px rgba(0, 123, 255, 0.2);
        }
        
        .room-type-card.selected {
            border-color: #007bff;
            background: #e3f2fd;
        }
        
        .room-card {
            background: white;
            border: 2px solid #e9ecef;
            border-radius: 15px;
            padding: 20px;
            margin-bottom: 15px;
            transition: all 0.3s ease;
            cursor: pointer;
        }
        
        .room-card:hover {
            border-color: #28a745;
            transform: translateY(-3px);
            box-shadow: 0 6px 20px rgba(40, 167, 69, 0.2);
        }
        
        .room-card.selected {
            border-color: #28a745;
            background: #e8f5e8;
        }
        
        .room-card .room-number {
            font-size: 1.2rem;
            font-weight: bold;
            color: #007bff;
        }
        
        .room-card .room-price {
            font-size: 1.1rem;
            font-weight: bold;
            color: #28a745;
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
        
        .step-number {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            background: #e9ecef;
            color: #6c757d;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: bold;
            margin-right: 10px;
        }
        
        .step.active .step-number {
            background: #007bff;
            color: white;
        }
        
        .step.completed .step-number {
            background: #28a745;
            color: white;
        }
        
        .step-text {
            font-weight: 500;
        }
        
        .step.active .step-text {
            color: #007bff;
        }
        
        .step.completed .step-text {
            color: #28a745;
        }
        
        .booking-summary {
            background: linear-gradient(135deg, #e3f2fd 0%, #f3e5f5 100%);
            border-radius: 15px;
            padding: 20px;
            border-left: 5px solid #2196f3;
        }
        
        .price-breakdown {
            background: white;
            border-radius: 10px;
            padding: 15px;
            margin-top: 15px;
        }
        
        .loading-overlay {
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0, 0, 0, 0.5);
            display: none;
            align-items: center;
            justify-content: center;
            z-index: 9999;
        }
        
        .loading-spinner {
            background: white;
            padding: 30px;
            border-radius: 15px;
            text-align: center;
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
            
            .step-indicator {
                flex-direction: column;
                align-items: center;
            }
            
            .step {
                margin: 10px 0;
            }
        }
    </style>
</head>
<body>
    <!-- Loading Overlay -->
    <div class="loading-overlay" id="loadingOverlay">
        <div class="loading-spinner">
            <div class="spinner-border text-primary" role="status">
                <span class="visually-hidden">Loading...</span>
            </div>
            <p class="mt-3 mb-0">Memproses booking...</p>
        </div>
    </div>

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
                <a href="booking.php" class="nav-link active">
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
                <li class="breadcrumb-item"><a href="dashboard.php">Dashboard</a></li>
                <li class="breadcrumb-item active">Booking Baru</li>
            </ol>
        </nav>

        <!-- Page Header -->
        <div class="page-header" data-aos="fade-down">
            <div class="d-flex justify-content-between align-items-center">
                <div>
                    <h1><i class="fas fa-plus-circle me-3"></i>Booking Kamar</h1>
                    <p>Pilih kamar dan tanggal untuk membuat reservasi baru</p>
                </div>
                <div>
                    <i class="fas fa-bed fa-3x opacity-50"></i>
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
                <div class="mt-3">
                    <a href="mybookings.php" class="btn btn-outline-success btn-sm">
                        <i class="fas fa-eye me-1"></i>Lihat Detail Booking
                    </a>
                    <a href="dashboard.php" class="btn btn-outline-primary btn-sm">
                        <i class="fas fa-home me-1"></i>Kembali ke Dashboard
                    </a>
                </div>
            </div>
        <?php endif; ?>

        <!-- Step Indicator -->
        <div class="step-indicator" data-aos="fade-in">
            <div class="step" id="step1">
                <div class="step-number">1</div>
                <div class="step-text">Pilih Tipe Kamar</div>
            </div>
            <div class="step" id="step2">
                <div class="step-number">2</div>
                <div class="step-text">Tanggal & Tamu</div>
            </div>
            <div class="step" id="step3">
                <div class="step-number">3</div>
                <div class="step-text">Pilih Kamar</div>
            </div>
            <div class="step" id="step4">
                <div class="step-number">4</div>
                <div class="step-text">Konfirmasi</div>
            </div>
        </div>

        <form method="POST" id="bookingForm">
            <div class="row">
                <div class="col-lg-8">
                    <!-- Step 1: Room Type Selection -->
                    <div class="card" data-aos="fade-right">
                        <div class="card-header">
                            <h5 class="mb-0">
                                <i class="fas fa-bed me-2"></i>Pilih Tipe Kamar
                            </h5>
                        </div>
                        <div class="card-body">
                            <?php if (empty($room_types)): ?>
                                <div class="text-center py-5">
                                    <i class="fas fa-exclamation-triangle fa-3x text-warning mb-3"></i>
                                    <h5 class="text-muted">Tidak ada kamar tersedia</h5>
                                    <p class="text-muted">Mohon hubungi resepsionis untuk informasi lebih lanjut.</p>
                                </div>
                            <?php else: ?>
                                <div class="row">
                                    <?php foreach ($room_types as $type): ?>
                                        <div class="col-md-6 col-lg-4">
                                            <div class="room-type-card" data-room-type="<?php echo htmlspecialchars($type['type_name']); ?>">
                                                <div class="text-center">
                                                    <i class="fas fa-bed fa-2x text-primary mb-3"></i>
                                                    <h5><?php echo htmlspecialchars($type['type_name']); ?></h5>
                                                    <p class="text-muted"><?php echo htmlspecialchars($type['bed_type']); ?></p>
                                                    <p class="text-success fw-bold">
                                                        Rp <?php echo number_format($type['price_per_night'], 0, ',', '.'); ?>/malam
                                                    </p>
                                                    <small class="text-muted">
                                                        <i class="fas fa-users me-1"></i>
                                                        Maksimal <?php echo $type['max_occupancy']; ?> tamu
                                                    </small><br>
                                                    <small class="text-muted">
                                                        <i class="fas fa-door-open me-1"></i>
                                                        <?php echo $type['total_rooms']; ?> kamar tersedia
                                                    </small>
                                                </div>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                                
                                <!-- Hidden inputs for room selection -->
                                <input type="hidden" name="room_type" id="room_type" value="<?php echo htmlspecialchars($room_type ?? ''); ?>">
                                <input type="hidden" name="bed_type" id="bed_type" value="<?php echo htmlspecialchars($bed_type ?? ''); ?>">
                            <?php endif; ?>
                        </div>
                    </div>

                    <!-- Step 2: Date and Guest Selection -->
                    <div class="card" data-aos="fade-right" data-aos-delay="200">
                        <div class="card-header">
                            <h5 class="mb-0">
                                <i class="fas fa-calendar-alt me-2"></i>Tanggal & Jumlah Tamu
                            </h5>
                        </div>
                        <div class="card-body">
                            <div class="row">
                                <div class="col-md-6">
                                    <div class="mb-3">
                                        <label for="check_in" class="form-label">
                                            <i class="fas fa-calendar-plus me-1"></i>Tanggal Check-in
                                        </label>
                                        <input type="date" class="form-control" id="check_in" name="check_in" 
                                               value="<?php echo htmlspecialchars($check_in ?? ''); ?>"
                                               min="<?php echo date('Y-m-d', strtotime('+1 day')); ?>" required>
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <div class="mb-3">
                                        <label for="check_out" class="form-label">
                                            <i class="fas fa-calendar-minus me-1"></i>Tanggal Check-out
                                        </label>
                                        <input type="date" class="form-control" id="check_out" name="check_out" 
                                               value="<?php echo htmlspecialchars($check_out ?? ''); ?>"
                                               min="<?php echo date('Y-m-d', strtotime('+2 days')); ?>" required>
                                    </div>
                                </div>
                            </div>
                            
                            <div class="row">
                                <div class="col-md-6">
                                    <div class="mb-3">
                                        <label for="guests" class="form-label">
                                            <i class="fas fa-users me-1"></i>Jumlah Tamu
                                        </label>
                                        <select class="form-select" id="guests" name="guests" required>
                                            <?php for ($i = 1; $i <= 10; $i++): ?>
                                                <option value="<?php echo $i; ?>" <?php echo (isset($guests) && $guests == $i) ? 'selected' : ''; ?>>
                                                    <?php echo $i; ?> Orang
                                                </option>
                                            <?php endfor; ?>
                                        </select>
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <div class="mb-3">
                                        <label class="form-label">
                                            <i class="fas fa-clock me-1"></i>Durasi Menginap
                                        </label>
                                        <div class="form-control" id="duration-display">
                                            Pilih tanggal terlebih dahulu
                                        </div>
                                    </div>
                                </div>
                            </div>
                            
                            <div class="d-grid">
                                <button type="button" class="btn btn-primary" id="checkAvailabilityBtn" disabled>
                                    <i class="fas fa-search me-2"></i>Cek Ketersediaan Kamar
                                </button>
                            </div>
                        </div>
                    </div>

                    <!-- Step 3: Available Rooms -->
                    <div class="card" id="availableRoomsCard" style="display: none;" data-aos="fade-right" data-aos-delay="400">
                        <div class="card-header">
                            <h5 class="mb-0">
                                <i class="fas fa-door-open me-2"></i>Kamar Tersedia
                                <span class="badge bg-light text-dark ms-2" id="roomCountBadge">0</span>
                            </h5>
                        </div>
                        <div class="card-body">
                            <div id="availableRoomsList">
                                <!-- Available rooms will be loaded here via AJAX -->
                            </div>
                            <input type="hidden" name="selected_room" id="selected_room" value="<?php echo htmlspecialchars($selected_room_id ?? ''); ?>">
                        </div>
                    </div>

                    <!-- Step 4: Special Requests -->
                    <div class="card" data-aos="fade-right" data-aos-delay="600">
                        <div class="card-header">
                            <h5 class="mb-0">
                                <i class="fas fa-comment-alt me-2"></i>Permintaan Khusus (Opsional)
                            </h5>
                        </div>
                        <div class="card-body">
                            <div class="mb-3">
                                <label for="special_requests" class="form-label">Permintaan Khusus</label>
                                <textarea class="form-control" id="special_requests" name="special_requests" rows="4" 
                                          placeholder="Contoh: Kamar non-smoking, lantai tinggi, late check-in, dll."><?php echo htmlspecialchars($special_requests ?? ''); ?></textarea>
                                <small class="text-muted">Kami akan berusaha memenuhi permintaan Anda sesuai ketersediaan.</small>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="col-lg-4">
                    <!-- Booking Summary -->
                    <div class="booking-summary" data-aos="fade-left">
                        <h5 class="mb-3">
                            <i class="fas fa-clipboard-list me-2"></i>Ringkasan Booking
                        </h5>
                        
                        <div id="bookingSummaryContent">
                            <div class="text-center text-muted">
                                <i class="fas fa-info-circle fa-2x mb-3"></i>
                                <p>Pilih kamar dan tanggal untuk melihat ringkasan booking</p>
                            </div>
                        </div>
                        
                        <div class="d-grid mt-3">
                            <button type="submit" class="btn btn-success btn-lg" id="submitBookingBtn" disabled>
                                <i class="fas fa-check-circle me-2"></i>Konfirmasi Booking
                            </button>
                        </div>
                    </div>

                    <!-- Hotel Information -->
                    <div class="card mt-3" data-aos="fade-left" data-aos-delay="200">
                        <div class="card-header">
                            <h6 class="mb-0">
                                <i class="fas fa-info-circle me-2"></i>Informasi Penting
                            </h6>
                        </div>
                        <div class="card-body">
                            <ul class="list-unstyled mb-0">
                                <li class="mb-2">
                                    <i class="fas fa-clock text-primary me-2"></i>
                                    <small>Check-in: 14:00 WIB</small>
                                </li>
                                <li class="mb-2">
                                    <i class="fas fa-clock text-warning me-2"></i>
                                    <small>Check-out: 12:00 WIB</small>
                                </li>
                                <li class="mb-2">
                                    <i class="fas fa-ban-smoking text-danger me-2"></i>
                                    <small>Hotel bebas rokok</small>
                                </li>
                                <li class="mb-2">
                                    <i class="fas fa-wifi text-success me-2"></i>
                                    <small>WiFi gratis</small>
                                </li>
                                <li class="mb-2">
                                    <i class="fas fa-car text-info me-2"></i>
                                    <small>Parkir tersedia</small>
                                </li>
                                <li>
                                    <i class="fas fa-phone text-primary me-2"></i>
                                    <small>Resepsionis 24 jam</small>
                                </li>
                            </ul>
                        </div>
                    </div>
                </div>
            </div>
        </form>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/aos@2.3.4/dist/aos.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/flatpickr"></script>
    <script>
        // Initialize AOS
        AOS.init({
            duration: 800,
            easing: 'ease-in-out',
            once: true
        });

        // Global variables
        let selectedRoomType = '';
        let selectedBedType = '';
        let selectedRoomId = 0;
        let currentStep = 1;

        // Initialize date pickers
        const checkInPicker = flatpickr("#check_in", {
            minDate: "today",
            dateFormat: "Y-m-d",
            onChange: function(selectedDates, dateStr, instance) {
                // Update check-out minimum date
                checkOutPicker.set('minDate', new Date(dateStr).fp_incr(1));
                updateDuration();
                resetAvailabilityCheck();
            }
        });

        const checkOutPicker = flatpickr("#check_out", {
            minDate: new Date().fp_incr(2),
            dateFormat: "Y-m-d",
            onChange: function(selectedDates, dateStr, instance) {
                updateDuration();
                resetAvailabilityCheck();
            }
        });

        // Room type selection
        document.querySelectorAll('.room-type-card').forEach(function(card) {
            card.addEventListener('click', function() {
                // Remove previous selection
                document.querySelectorAll('.room-type-card').forEach(c => c.classList.remove('selected'));
                
                // Add selection to clicked card
                this.classList.add('selected');
                
                // Update hidden inputs
                selectedRoomType = this.dataset.roomType;
                selectedBedType = this.dataset.bedType;
                document.getElementById('room_type').value = selectedRoomType;
                document.getElementById('bed_type').value = selectedBedType;
                
                // Update step indicator
                updateStepIndicator(1);
                resetAvailabilityCheck();
                validateForm();
            });
        });

        // Update duration display
        function updateDuration() {
            const checkIn = document.getElementById('check_in').value;
            const checkOut = document.getElementById('check_out').value;
            const durationDisplay = document.getElementById('duration-display');
            
            if (checkIn && checkOut) {
                const checkinDate = new Date(checkIn);
                const checkoutDate = new Date(checkOut);
                const timeDiff = checkoutDate.getTime() - checkinDate.getTime();
                const nights = Math.ceil(timeDiff / (1000 * 3600 * 24));
                
                if (nights > 0) {
                    durationDisplay.innerHTML = `<i class="fas fa-moon text-primary me-2"></i>${nights} malam`;
                    updateStepIndicator(2);
                } else {
                    durationDisplay.innerHTML = 'Tanggal tidak valid';
                }
            } else {
                durationDisplay.innerHTML = 'Pilih tanggal terlebih dahulu';
            }
            
            validateForm();
        }

        // Reset availability check
        function resetAvailabilityCheck() {
            document.getElementById('availableRoomsCard').style.display = 'none';
            document.getElementById('selected_room').value = '';
            selectedRoomId = 0;
            updateBookingSummary();
            validateForm();
        }

        // Check room availability
        document.getElementById('checkAvailabilityBtn').addEventListener('click', function() {
            const roomType = document.getElementById('room_type').value;
            const bedType = document.getElementById('bed_type').value;
            const checkIn = document.getElementById('check_in').value;
            const checkOut = document.getElementById('check_out').value;
            const guests = document.getElementById('guests').value;
            
            if (!roomType || !bedType || !checkIn || !checkOut || !guests) {
                alert('Mohon lengkapi semua field terlebih dahulu');
                return;
            }
            
            // Show loading
            this.disabled = true;
            this.innerHTML = '<i class="fas fa-spinner fa-spin me-2"></i>Mengecek ketersediaan...';
            
            // AJAX request
            fetch(`?action=check_availability&room_type=${encodeURIComponent(roomType)}&bed_type=${encodeURIComponent(bedType)}&check_in=${checkIn}&check_out=${checkOut}&guests=${guests}`)
                .then(response => response.json())
                .then(data => {
                    if (data.success) {
                        displayAvailableRooms(data.rooms);
                        document.getElementById('roomCountBadge').textContent = data.count;
                        document.getElementById('availableRoomsCard').style.display = 'block';
                        
                        if (data.count > 0) {
                            updateStepIndicator(3);
                        }
                        
                        // Scroll to available rooms
                        document.getElementById('availableRoomsCard').scrollIntoView({
                            behavior: 'smooth',
                            block: 'start'
                        });
                    } else {
                        alert('Error: ' + data.error);
                    }
                })
                .catch(error => {
                    console.error('Error:', error);
                    alert('Terjadi kesalahan saat mengecek ketersediaan');
                })
                .finally(() => {
                    // Reset button
                    this.disabled = false;
                    this.innerHTML = '<i class="fas fa-search me-2"></i>Cek Ketersediaan Kamar';
                });
        });

        // Display available rooms
        function displayAvailableRooms(rooms) {
            const container = document.getElementById('availableRoomsList');
            
            if (rooms.length === 0) {
                container.innerHTML = `
                    <div class="text-center py-5">
                        <i class="fas fa-bed fa-3x text-muted mb-3"></i>
                        <h5 class="text-muted">Tidak ada kamar tersedia</h5>
                        <p class="text-muted">Mohon pilih tanggal lain atau tipe kamar berbeda.</p>
                    </div>
                `;
                return;
            }
            
            let html = '<div class="row">';
            
            rooms.forEach(function(room) {
                html += `
                    <div class="col-md-6">
                        <div class="room-card" data-room-id="${room.room_id}" data-price="${room.price_per_night}">
                            <div class="d-flex justify-content-between align-items-center mb-2">
                                <div class="room-number">Kamar ${room.room_number}</div>
                                <div class="room-price">Rp ${parseInt(room.price_per_night).toLocaleString('id-ID')}/malam</div>
                            </div>
                            <div class="text-muted mb-2">
                                <i class="fas fa-users me-1"></i>
                                Maksimal ${room.max_occupancy} tamu
                            </div>
                            <div class="d-flex justify-content-between align-items-center">
                                <span class="badge bg-success">Tersedia</span>
                                <button type="button" class="btn btn-outline-primary btn-sm select-room-btn" data-room-id="${room.room_id}">
                                    <i class="fas fa-check me-1"></i>Pilih
                                </button>
                            </div>
                        </div>
                    </div>
                `;
            });
            
            html += '</div>';
            container.innerHTML = html;
            
            // Add event listeners to room selection
            document.querySelectorAll('.room-card').forEach(function(card) {
                card.addEventListener('click', function() {
                    selectRoom(this.dataset.roomId, this.dataset.price);
                });
            });
            
            document.querySelectorAll('.select-room-btn').forEach(function(btn) {
                btn.addEventListener('click', function(e) {
                    e.stopPropagation();
                    const roomId = this.dataset.roomId;
                    const roomCard = document.querySelector(`[data-room-id="${roomId}"]`);
                    selectRoom(roomId, roomCard.dataset.price);
                });
            });
        }

        // Select room
        function selectRoom(roomId, price) {
            // Remove previous selection
            document.querySelectorAll('.room-card').forEach(c => c.classList.remove('selected'));
            
            // Add selection to clicked room
            document.querySelector(`[data-room-id="${roomId}"]`).classList.add('selected');
            
            // Update selected room
            selectedRoomId = roomId;
            document.getElementById('selected_room').value = roomId;
            
            // Update step indicator
            updateStepIndicator(4);
            
            // Update booking summary
            updateBookingSummary();
            validateForm();
        }

        // Update booking summary
        function updateBookingSummary() {
            const summaryContent = document.getElementById('bookingSummaryContent');
            
            if (!selectedRoomType || !selectedRoomId) {
                summaryContent.innerHTML = `
                    <div class="text-center text-muted">
                        <i class="fas fa-info-circle fa-2x mb-3"></i>
                        <p>Pilih kamar dan tanggal untuk melihat ringkasan booking</p>
                    </div>
                `;
                return;
            }
            
            const checkIn = document.getElementById('check_in').value;
            const checkOut = document.getElementById('check_out').value;
            const guests = document.getElementById('guests').value;
            
            if (!checkIn || !checkOut) {
                return;
            }
            
            // Calculate nights and total
            const checkinDate = new Date(checkIn);
            const checkoutDate = new Date(checkOut);
            const nights = Math.ceil((checkoutDate.getTime() - checkinDate.getTime()) / (1000 * 3600 * 24));
            
            const selectedRoomCard = document.querySelector(`[data-room-id="${selectedRoomId}"]`);
            const pricePerNight = selectedRoomCard ? parseInt(selectedRoomCard.dataset.price) : 0;
            const totalAmount = pricePerNight * nights;
            
            const roomNumber = selectedRoomCard ? selectedRoomCard.querySelector('.room-number').textContent : '';
            
            summaryContent.innerHTML = `
                <div class="mb-3">
                    <strong>Tipe Kamar:</strong><br>
                    <span class="text-muted">${selectedRoomType} - ${selectedBedType}</span>
                </div>
                
                <div class="mb-3">
                    <strong>Kamar:</strong><br>
                    <span class="text-muted">${roomNumber}</span>
                </div>
                
                <div class="mb-3">
                    <strong>Tanggal:</strong><br>
                    <span class="text-muted">${formatDate(checkIn)} - ${formatDate(checkOut)}</span>
                </div>
                
                <div class="mb-3">
                    <strong>Durasi:</strong><br>
                    <span class="text-muted">${nights} malam</span>
                </div>
                
                <div class="mb-3">
                    <strong>Jumlah Tamu:</strong><br>
                    <span class="text-muted">${guests} orang</span>
                </div>
                
                <div class="price-breakdown">
                    <div class="d-flex justify-content-between mb-2">
                        <span>Tarif per malam:</span>
                        <span>Rp ${pricePerNight.toLocaleString('id-ID')}</span>
                    </div>
                    <div class="d-flex justify-content-between mb-2">
                        <span>Jumlah malam:</span>
                        <span>${nights} malam</span>
                    </div>
                    <hr>
                    <div class="d-flex justify-content-between fw-bold">
                        <span>Total:</span>
                        <span class="text-success">Rp ${totalAmount.toLocaleString('id-ID')}</span>
                    </div>
                </div>
            `;
        }

        // Format date for display
        function formatDate(dateStr) {
            const date = new Date(dateStr);
            const options = { day: '2-digit', month: 'long', year: 'numeric' };
            return date.toLocaleDateString('id-ID', options);
        }

        // Update step indicator
        function updateStepIndicator(step) {
            currentStep = step;
            
            for (let i = 1; i <= 4; i++) {
                const stepEl = document.getElementById(`step${i}`);
                stepEl.classList.remove('active', 'completed');
                
                if (i < step) {
                    stepEl.classList.add('completed');
                } else if (i === step) {
                    stepEl.classList.add('active');
                }
            }
        }

        // Validate form
        function validateForm() {
            const checkAvailabilityBtn = document.getElementById('checkAvailabilityBtn');
            const submitBookingBtn = document.getElementById('submitBookingBtn');
            
            // Check availability button validation
            const hasRoomType = selectedRoomType && selectedBedType;
            const hasValidDates = document.getElementById('check_in').value && document.getElementById('check_out').value;
            const hasGuests = document.getElementById('guests').value;
            
            checkAvailabilityBtn.disabled = !(hasRoomType && hasValidDates && hasGuests);
            
            // Submit button validation
            const hasSelectedRoom = selectedRoomId > 0;
            submitBookingBtn.disabled = !(hasRoomType && hasValidDates && hasGuests && hasSelectedRoom);
        }

        // Form submission
        document.getElementById('bookingForm').addEventListener('submit', function(e) {
            if (!validateFormSubmission()) {
                e.preventDefault();
                return false;
            }
            
            // Show loading overlay
            document.getElementById('loadingOverlay').style.display = 'flex';
        });

        // Validate form submission
        function validateFormSubmission() {
            if (!selectedRoomType || !selectedBedType) {
                alert('Mohon pilih tipe kamar');
                return false;
            }
            
            if (!document.getElementById('check_in').value || !document.getElementById('check_out').value) {
                alert('Mohon pilih tanggal check-in dan check-out');
                return false;
            }
            
            if (!selectedRoomId) {
                alert('Mohon pilih kamar yang tersedia');
                return false;
            }
            
            return true;
        }

        // Initialize form validation
        document.addEventListener('DOMContentLoaded', function() {
            // Set initial values if they exist
            if (document.getElementById('room_type').value) {
                selectedRoomType = document.getElementById('room_type').value;
                selectedBedType = document.getElementById('bed_type').value;
                
                // Select the corresponding room type card
                const roomTypeCard = document.querySelector(`[data-room-type="${selectedRoomType}"][data-bed-type="${selectedBedType}"]`);
                if (roomTypeCard) {
                    roomTypeCard.classList.add('selected');
                    updateStepIndicator(1);
                }
            }
            
            if (document.getElementById('selected_room').value) {
                selectedRoomId = parseInt(document.getElementById('selected_room').value);
            }
            
            // Update duration on load
            updateDuration();
            validateForm();
        });

        // Auto-hide alerts after 5 seconds
        setTimeout(function() {
            const alerts = document.querySelectorAll('.alert');
            alerts.forEach(function(alert) {
                const bsAlert = new bootstrap.Alert(alert);
                bsAlert.close();
            });
        }, 5000);

        // Update guests selection based on room capacity
        document.getElementById('guests').addEventListener('change', function() {
            resetAvailabilityCheck();
            validateForm();
        });
    </script>
</body>
</html>
