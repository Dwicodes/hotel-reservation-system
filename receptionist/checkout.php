<?php
/**
 * ============================================================================
 * HOTEL RESERVATION SYSTEM - RECEPTIONIST CHECK-OUT
 * ============================================================================
 * Version: 1.0
 * Date: 2019-07-26
 * Description: Guest check-out process management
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
$bill_calculation = null;

/**
 * Search booking by booking number for checkout
 */
function searchBookingForCheckout($booking_number) {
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
 * Calculate bill for checkout
 */
function calculateBill($booking_data, $actual_checkout_date) {
    $checkin_date = new DateTime($booking_data['actual_check_in']);
    $checkout_date = new DateTime($actual_checkout_date);
    $planned_checkout = new DateTime($booking_data['check_out_date']);
    
    // Calculate actual nights stayed
    $nights_stayed = $checkin_date->diff($checkout_date)->days;
    if ($nights_stayed < 1) {
        $nights_stayed = 1; // Minimum 1 night charge
    }
    
    // Calculate planned nights
    $planned_nights = $checkin_date->diff($planned_checkout)->days;
    
    // Base cost calculation
    $room_rate = (float)$booking_data['price_per_night'];
    $base_cost = $nights_stayed * $room_rate;
    
    // Calculate additional charges or refunds
    $extra_nights = max(0, $nights_stayed - $planned_nights);
    $extra_charges = $extra_nights * $room_rate;
    
    // Early checkout (no refund policy)
    $early_checkout_nights = max(0, $planned_nights - $nights_stayed);
    
    // Tax calculation (10%)
    $tax_rate = 0.10;
    $tax_amount = $base_cost * $tax_rate;
    
    // Service charge (5%)
    $service_rate = 0.05;
    $service_charge = $base_cost * $service_rate;
    
    // Total calculation
    $subtotal = $base_cost;
    $total_amount = $subtotal + $tax_amount + $service_charge;
    
    return [
        'checkin_date' => $checkin_date->format('Y-m-d H:i'),
        'checkout_date' => $checkout_date->format('Y-m-d H:i'),
        'planned_checkout' => $planned_checkout->format('Y-m-d'),
        'nights_stayed' => $nights_stayed,
        'planned_nights' => $planned_nights,
        'extra_nights' => $extra_nights,
        'early_checkout_nights' => $early_checkout_nights,
        'room_rate' => $room_rate,
        'base_cost' => $base_cost,
        'extra_charges' => $extra_charges,
        'tax_amount' => $tax_amount,
        'service_charge' => $service_charge,
        'subtotal' => $subtotal,
        'total_amount' => $total_amount
    ];
}

/**
 * Process check-out
 */
function processCheckout($booking_id, $actual_checkout_date, $bill_data, $payment_method = 'cash', $notes = '') {
    global $conn;
    
    // Start transaction
    $conn->begin_transaction();
    
    try {
        // Update booking status to completed/checked-out
        $stmt = $conn->prepare("
            UPDATE bookings 
            SET booking_status = 'completed', 
                actual_check_out = ?, 
                total_amount = ?,
                payment_method = ?,
                checkout_notes = ?,
                updated_at = NOW()
            WHERE booking_id = ?
        ");
        $stmt->bind_param("sdssi", $actual_checkout_date, $bill_data['total_amount'], $payment_method, $notes, $booking_id);
        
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
        
        // Update room status to maintenance (needs cleaning)
        $room_update_stmt = $conn->prepare("
            UPDATE rooms 
            SET status = 'maintenance', 
                updated_at = NOW()
            WHERE room_id = ?
        ");
        $room_update_stmt->bind_param("i", $room_data['room_id']);
        
        if (!$room_update_stmt->execute()) {
            throw new Exception('Gagal mengupdate status kamar: ' . $room_update_stmt->error);
        }
        $room_update_stmt->close();
        
        // Insert payment record
        $payment_stmt = $conn->prepare("
            INSERT INTO payments (booking_id, amount, payment_method, payment_status, payment_date, created_at)
            VALUES (?, ?, ?, 'completed', ?, NOW())
        ");
        $payment_stmt->bind_param("idss", $booking_id, $bill_data['total_amount'], $payment_method, $actual_checkout_date);
        
        if (!$payment_stmt->execute()) {
            // Payment table might not exist, continue without error
            error_log('Payment table insert failed: ' . $payment_stmt->error);
        }
        $payment_stmt->close();
        
        // Log activity
        log_activity('checkout', "Guest checked-out for booking ID: $booking_id, Total: " . number_format($bill_data['total_amount'], 2), 'bookings', $booking_id);
        
        // Commit transaction
        $conn->commit();
        
        return ['success' => true, 'message' => 'Check-out berhasil! Pembayaran telah diselesaikan.'];
        
    } catch (Exception $e) {
        // Rollback transaction
        $conn->rollback();
        return ['success' => false, 'message' => $e->getMessage()];
    }
}

/**
 * Get today's check-outs for quick reference
 */
function getTodayCheckouts() {
    global $conn;
    
    $stmt = $conn->prepare("
        SELECT b.booking_number, b.actual_check_out, b.total_amount, u.first_name, u.last_name, r.room_number
        FROM bookings b
        JOIN users u ON b.user_id = u.user_id
        JOIN rooms r ON b.room_id = r.room_id
        WHERE DATE(b.actual_check_out) = CURDATE()
        AND b.booking_status = 'completed'
        ORDER BY b.actual_check_out DESC
        LIMIT 10
    ");
    $stmt->execute();
    $result = $stmt->get_result();
    $checkouts = $result->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    
    return $checkouts;
}

/**
 * Get pending checkouts (guests due to checkout today)
 */
function getPendingCheckouts() {
    global $conn;
    
    $stmt = $conn->prepare("
        SELECT b.booking_number, b.check_out_date, u.first_name, u.last_name, r.room_number, rt.type_name
        FROM bookings b
        JOIN users u ON b.user_id = u.user_id
        JOIN rooms r ON b.room_id = r.room_id
        JOIN room_types rt ON r.type_id = rt.type_id
        WHERE DATE(b.check_out_date) <= CURDATE()
        AND b.booking_status = 'checked-in'
        ORDER BY b.check_out_date ASC
        LIMIT 10
    ");
    $stmt->execute();
    $result = $stmt->get_result();
    $pending = $result->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    
    return $pending;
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
                    $booking_info = searchBookingForCheckout($booking_number);
                    $search_performed = true;
                    
                    if (!$booking_info) {
                        $error_message = 'Booking dengan nomor tersebut tidak ditemukan.';
                    } elseif ($booking_info['booking_status'] === 'completed') {
                        $error_message = 'Tamu sudah melakukan check-out sebelumnya.';
                    } elseif ($booking_info['booking_status'] === 'cancelled') {
                        $error_message = 'Booking telah dibatalkan.';
                    } elseif ($booking_info['booking_status'] !== 'checked-in') {
                        $error_message = 'Tamu belum melakukan check-in. Status: ' . ucfirst($booking_info['booking_status']);
                    } else {
                        // Calculate bill
                        $checkout_date = date('Y-m-d H:i');
                        $bill_calculation = calculateBill($booking_info, $checkout_date);
                    }
                }
                break;
                
            case 'checkout':
                $booking_id = (int)$_POST['booking_id'];
                $guest_name = sanitize_input($_POST['guest_name']);
                $checkout_date = sanitize_input($_POST['checkout_date']);
                $checkout_time = sanitize_input($_POST['checkout_time']);
                $payment_method = sanitize_input($_POST['payment_method']);
                $checkout_notes = sanitize_input($_POST['checkout_notes'] ?? '');
                
                // Validate input
                if ($booking_id <= 0) {
                    $error_message = 'ID booking tidak valid.';
                } elseif (empty($guest_name)) {
                    $error_message = 'Nama tamu harus diisi.';
                } elseif (empty($checkout_date) || empty($checkout_time)) {
                    $error_message = 'Tanggal dan waktu check-out harus diisi.';
                } elseif (empty($payment_method)) {
                    $error_message = 'Metode pembayaran harus dipilih.';
                } else {
                    // Combine date and time
                    $actual_checkout_date = $checkout_date . ' ' . $checkout_time;
                    
                    // Validate date format
                    if (!DateTime::createFromFormat('Y-m-d H:i', $actual_checkout_date)) {
                        $error_message = 'Format tanggal atau waktu tidak valid.';
                    } else {
                        // Get booking info again to verify
                        $booking_info = searchBookingForCheckout($_POST['original_booking_number']);
                        
                        if (!$booking_info || $booking_info['booking_id'] != $booking_id) {
                            $error_message = 'Data booking tidak valid.';
                        } elseif ($booking_info['booking_status'] !== 'checked-in') {
                            $error_message = 'Booking tidak dapat di-check-out. Status: ' . ucfirst($booking_info['booking_status']);
                        } else {
                            // Verify guest name matches
                            $full_name = $booking_info['first_name'] . ' ' . $booking_info['last_name'];
                            if (strtolower(trim($guest_name)) !== strtolower(trim($full_name))) {
                                $error_message = 'Nama tamu tidak sesuai dengan data booking.';
                            } else {
                                // Calculate final bill
                                $bill_calculation = calculateBill($booking_info, $actual_checkout_date);
                                
                                // Process check-out
                                $result = processCheckout($booking_id, $actual_checkout_date, $bill_calculation, $payment_method, $checkout_notes);
                                
                                if ($result['success']) {
                                    $success_message = $result['message'];
                                    $booking_info = null; // Clear booking info after successful check-out
                                    $search_performed = false;
                                    $bill_calculation = null;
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

// Get today's data for display
$today_checkouts = getTodayCheckouts();
$pending_checkouts = getPendingCheckouts();
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Check-out Tamu - <?php echo APP_NAME; ?></title>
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
            background: linear-gradient(135deg, #dc3545 0%, #fd7e14 100%);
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
            background: linear-gradient(135deg, #dc3545 0%, #fd7e14 100%);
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
            border-color: #dc3545;
            box-shadow: 0 0 0 0.2rem rgba(220, 53, 69, 0.25);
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
        
        .btn-danger {
            background: linear-gradient(135deg, #dc3545 0%, #c82333 100%);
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
            background: linear-gradient(135deg, #fff3cd 0%, #ffeaa7 100%);
            border-radius: 15px;
            padding: 25px;
            margin-bottom: 20px;
            border-left: 5px solid #ffc107;
        }
        
        .bill-summary {
            background: linear-gradient(135deg, #e3f2fd 0%, #bbdefb 100%);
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
            min-width: 140px;
            display: inline-block;
        }
        
        .info-value {
            color: #212529;
        }
        
        .bill-item {
            display: flex;
            justify-content: between;
            margin-bottom: 8px;
            padding: 5px 0;
        }
        
        .bill-label {
            flex: 1;
            font-weight: 500;
        }
        
        .bill-amount {
            font-weight: 600;
            color: #495057;
        }
        
        .bill-total {
            border-top: 2px solid #dee2e6;
            margin-top: 15px;
            padding-top: 15px;
            font-size: 1.2rem;
            font-weight: bold;
        }
        
        .status-badge {
            padding: 5px 12px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
            text-transform: uppercase;
        }
        
        .status-checked-in {
            background-color: #cce5ff;
            color: #004085;
        }
        
        .status-completed {
            background-color: #d4edda;
            color: #155724;
        }
        
        .table {
            background: white;
            border-radius: 10px;
            overflow: hidden;
        }
        
        .table thead th {
            background: linear-gradient(135deg, #dc3545 0%, #fd7e14 100%);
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
            color: #dc3545;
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
        
        .checkout-form {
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
            background: #dc3545;
            color: white;
        }
        
        .step.completed .step-circle {
            background: #28a745;
            color: white;
        }
        
        .step.inactive .step-circle {
            background: #e9ecef;
            color: #6c757d;
        }
        
        .payment-methods {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
            gap: 10px;
            margin-top: 10px;
        }
        
        .payment-method {
            border: 2px solid #e9ecef;
            border-radius: 8px;
            padding: 15px;
            text-align: center;
            transition: all 0.3s ease;
            cursor: pointer;
        }
        
        .payment-method:hover {
            border-color: #dc3545;
        }
        
        .payment-method.selected {
            border-color: #dc3545;
            background-color: #fff5f5;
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
                <a href="checkin.php" class="nav-link">
                    <i class="fas fa-sign-in-alt"></i>
                    Check-in
                </a>
                <a href="checkout.php" class="nav-link active">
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
                <li class="breadcrumb-item active">Check-out Tamu</li>
            </ol>
        </nav>

        <!-- Page Header -->
        <div class="page-header" data-aos="fade-down">
            <div class="d-flex justify-content-between align-items-center">
                <div>
                    <h1><i class="fas fa-sign-out-alt me-3"></i>Check-out Tamu</h1>
                    <p>Proses pembayaran dan penyelesaian masa menginap</p>
                </div>
                <div>
                    <i class="fas fa-receipt fa-3x opacity-50"></i>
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
                <span>Pembayaran & Check-out</span>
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
                        Cari Data Booking untuk Check-out
                    </h4>
                    
                    <form method="POST" action="">
                        <input type="hidden" name="action" value="search">
                        <input type="hidden" name="csrf_token" value="<?php echo generate_csrf_token(); ?>">
                        
                        <div class="row g-3">
                            <div class="col-md-8">
                                <label for="booking_number" class="form-label">Nomor Booking *</label>
                                <input type="text" class="form-control" id="booking_number" name="booking_number" 
                                       placeholder="Masukkan nomor booking (contoh: BK202508100001)" required>
                                <small class="form-text text-muted">Masukkan nomor booking tamu yang akan check-out</small>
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

                <!-- Booking Information & Checkout Form -->
                <?php if ($booking_info && $bill_calculation && empty($error_message)): ?>
                <!-- Booking Info -->
                <div class="booking-info" data-aos="fade-up">
                    <h4 class="mb-4">
                        <i class="fas fa-info-circle me-2 text-warning"></i>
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
                                <span class="info-value"><strong><?php echo htmlspecialchars($booking_info['room_number']); ?></strong> - <?php echo htmlspecialchars($booking_info['type_name']); ?></span>
                            </div>
                            <div class="info-item">
                                <span class="info-label">Check-in Aktual:</span>
                                <span class="info-value"><?php echo date('d/m/Y H:i', strtotime($booking_info['actual_check_in'])); ?></span>
                            </div>
                            <div class="info-item">
                                <span class="info-label">Check-out Rencana:</span>
                                <span class="info-value"><?php echo date('d/m/Y', strtotime($booking_info['check_out_date'])); ?></span>
                            </div>
                            <div class="info-item">
                                <span class="info-label">Status:</span>
                                <span class="status-badge status-checked-in"><?php echo ucfirst($booking_info['booking_status']); ?></span>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Bill Summary -->
                <div class="bill-summary" data-aos="fade-up" data-aos-delay="100">
                    <h4 class="mb-4">
                        <i class="fas fa-calculator me-2 text-info"></i>
                        Rincian Tagihan
                    </h4>
                    
                    <div class="row">
                        <div class="col-md-6">
                            <div class="bill-item">
                                <span class="bill-label">Malam Menginap:</span>
                                <span class="bill-amount"><?php echo $bill_calculation['nights_stayed']; ?> malam</span>
                            </div>
                            <div class="bill-item">
                                <span class="bill-label">Tarif per Malam:</span>
                                <span class="bill-amount">Rp <?php echo number_format($bill_calculation['room_rate'], 0, ',', '.'); ?></span>
                            </div>
                            <div class="bill-item">
                                <span class="bill-label">Subtotal Kamar:</span>
                                <span class="bill-amount">Rp <?php echo number_format($bill_calculation['base_cost'], 0, ',', '.'); ?></span>
                            </div>
                            <?php if ($bill_calculation['extra_nights'] > 0): ?>
                            <div class="bill-item text-warning">
                                <span class="bill-label">Malam Tambahan (<?php echo $bill_calculation['extra_nights']; ?>):</span>
                                <span class="bill-amount">Rp <?php echo number_format($bill_calculation['extra_charges'], 0, ',', '.'); ?></span>
                            </div>
                            <?php endif; ?>
                        </div>
                        <div class="col-md-6">
                            <div class="bill-item">
                                <span class="bill-label">Pajak (10%):</span>
                                <span class="bill-amount">Rp <?php echo number_format($bill_calculation['tax_amount'], 0, ',', '.'); ?></span>
                            </div>
                            <div class="bill-item">
                                <span class="bill-label">Service Charge (5%):</span>
                                <span class="bill-amount">Rp <?php echo number_format($bill_calculation['service_charge'], 0, ',', '.'); ?></span>
                            </div>
                            <?php if ($bill_calculation['early_checkout_nights'] > 0): ?>
                            <div class="bill-item text-info">
                                <span class="bill-label">Early Checkout:</span>
                                <span class="bill-amount"><?php echo $bill_calculation['early_checkout_nights']; ?> malam (no refund)</span>
                            </div>
                            <?php endif; ?>
                        </div>
                    </div>
                    
                    <div class="bill-total d-flex justify-content-between">
                        <span>TOTAL PEMBAYARAN:</span>
                        <span class="text-danger">Rp <?php echo number_format($bill_calculation['total_amount'], 0, ',', '.'); ?></span>
                    </div>
                </div>

                <!-- Checkout Form -->
                <div class="checkout-form" data-aos="fade-up" data-aos-delay="200">
                    <h4 class="mb-4">
                        <i class="fas fa-credit-card me-2 text-success"></i>
                        Form Check-out & Pembayaran
                    </h4>
                    
                    <form method="POST" action="">
                        <input type="hidden" name="action" value="checkout">
                        <input type="hidden" name="booking_id" value="<?php echo $booking_info['booking_id']; ?>">
                        <input type="hidden" name="original_booking_number" value="<?php echo htmlspecialchars($booking_info['booking_number']); ?>">
                        <input type="hidden" name="csrf_token" value="<?php echo generate_csrf_token(); ?>">
                        
                        <div class="row g-3">
                            <div class="col-md-6">
                                <label for="guest_name" class="form-label">Nama Tamu (untuk verifikasi) *</label>
                                <input type="text" class="form-control" id="guest_name" name="guest_name" 
                                       value="<?php echo htmlspecialchars($booking_info['first_name'] . ' ' . $booking_info['last_name']); ?>" 
                                       required readonly>
                            </div>
                            
                            <div class="col-md-3">
                                <label for="checkout_date" class="form-label">Tanggal Check-out *</label>
                                <input type="date" class="form-control" id="checkout_date" name="checkout_date" 
                                       value="<?php echo date('Y-m-d'); ?>" required>
                            </div>
                            
                            <div class="col-md-3">
                                <label for="checkout_time" class="form-label">Waktu Check-out *</label>
                                <input type="time" class="form-control" id="checkout_time" name="checkout_time" 
                                       value="<?php echo date('H:i'); ?>" required>
                            </div>
                            
                            <div class="col-12">
                                <label class="form-label">Metode Pembayaran *</label>
                                <div class="payment-methods">
                                    <div class="payment-method" onclick="selectPayment('cash')">
                                        <i class="fas fa-money-bill-wave fa-2x text-success mb-2"></i><br>
                                        <strong>Cash</strong><br>
                                        <small>Tunai</small>
                                    </div>
                                    <div class="payment-method" onclick="selectPayment('credit_card')">
                                        <i class="fas fa-credit-card fa-2x text-primary mb-2"></i><br>
                                        <strong>Credit Card</strong><br>
                                        <small>Kartu Kredit</small>
                                    </div>
                                    <div class="payment-method" onclick="selectPayment('debit_card')">
                                        <i class="fas fa-credit-card fa-2x text-info mb-2"></i><br>
                                        <strong>Debit Card</strong><br>
                                        <small>Kartu Debit</small>
                                    </div>
                                    <div class="payment-method" onclick="selectPayment('bank_transfer')">
                                        <i class="fas fa-university fa-2x text-warning mb-2"></i><br>
                                        <strong>Transfer</strong><br>
                                        <small>Bank Transfer</small>
                                    </div>
                                </div>
                                <input type="hidden" id="payment_method" name="payment_method" required>
                            </div>
                            
                            <div class="col-12">
                                <label for="checkout_notes" class="form-label">Catatan Check-out (opsional)</label>
                                <textarea class="form-control" id="checkout_notes" name="checkout_notes" 
                                          rows="3" placeholder="Masukkan catatan check-out (kondisi kamar, feedback tamu, dll.)"></textarea>
                            </div>
                            
                            <div class="col-12">
                                <div class="d-flex gap-3">
                                    <button type="submit" class="btn btn-danger">
                                        <i class="fas fa-check me-2"></i>Proses Check-out & Pembayaran
                                    </button>
                                    <a href="checkout.php" class="btn btn-secondary">
                                        <i class="fas fa-times me-2"></i>Batal
                                    </a>
                                </div>
                            </div>
                        </div>
                    </form>
                </div>
                <?php endif; ?>
            </div>

            <!-- Sidebar Information -->
            <div class="col-lg-4">
                <!-- Pending Checkouts -->
                <div class="card" data-aos="fade-left">
                    <div class="card-header">
                        <h5 class="mb-0">
                            <i class="fas fa-exclamation-circle me-2"></i>Jatuh Tempo Check-out
                            <span class="badge bg-light text-dark ms-2"><?php echo count($pending_checkouts); ?></span>
                        </h5>
                    </div>
                    <div class="card-body p-0">
                        <?php if (empty($pending_checkouts)): ?>
                            <div class="text-center py-4">
                                <i class="fas fa-check-circle fa-3x text-success mb-3"></i>
                                <p class="text-muted">Tidak ada tamu yang jatuh tempo check-out.</p>
                            </div>
                        <?php else: ?>
                            <div class="table-responsive">
                                <table class="table table-sm mb-0">
                                    <thead>
                                        <tr>
                                            <th>Tamu</th>
                                            <th>Kamar</th>
                                            <th>Jadwal</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($pending_checkouts as $pending): ?>
                                            <tr class="<?php echo (strtotime($pending['check_out_date']) < time()) ? 'table-warning' : ''; ?>">
                                                <td>
                                                    <small>
                                                        <strong><?php echo htmlspecialchars($pending['first_name'] . ' ' . $pending['last_name']); ?></strong><br>
                                                        <span class="text-muted"><?php echo htmlspecialchars($pending['booking_number']); ?></span>
                                                    </small>
                                                </td>
                                                <td>
                                                    <span class="badge bg-warning text-dark"><?php echo htmlspecialchars($pending['room_number']); ?></span><br>
                                                    <small><?php echo htmlspecialchars($pending['type_name']); ?></small>
                                                </td>
                                                <td>
                                                    <small><?php echo date('d/m/Y', strtotime($pending['check_out_date'])); ?></small>
                                                    <?php if (strtotime($pending['check_out_date']) < time()): ?>
                                                        <br><span class="text-danger"><small>Terlambat</small></span>
                                                    <?php endif; ?>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- Today's Checkouts -->
                <div class="card" data-aos="fade-left" data-aos-delay="200">
                    <div class="card-header">
                        <h5 class="mb-0">
                            <i class="fas fa-clock me-2"></i>Check-out Hari Ini
                            <span class="badge bg-light text-dark ms-2"><?php echo count($today_checkouts); ?></span>
                        </h5>
                    </div>
                    <div class="card-body p-0">
                        <?php if (empty($today_checkouts)): ?>
                            <div class="text-center py-4">
                                <i class="fas fa-calendar-day fa-3x text-muted mb-3"></i>
                                <p class="text-muted">Belum ada check-out hari ini.</p>
                            </div>
                        <?php else: ?>
                            <div class="table-responsive">
                                <table class="table table-sm mb-0">
                                    <thead>
                                        <tr>
                                            <th>Waktu</th>
                                            <th>Tamu</th>
                                            <th>Total</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($today_checkouts as $checkout): ?>
                                            <tr>
                                                <td>
                                                    <small><?php echo date('H:i', strtotime($checkout['actual_check_out'])); ?></small>
                                                </td>
                                                <td>
                                                    <small>
                                                        <strong><?php echo htmlspecialchars($checkout['first_name'] . ' ' . $checkout['last_name']); ?></strong><br>
                                                        <span class="text-muted"><?php echo htmlspecialchars($checkout['booking_number']); ?></span><br>
                                                        <span class="badge bg-danger"><?php echo htmlspecialchars($checkout['room_number']); ?></span>
                                                    </small>
                                                </td>
                                                <td>
                                                    <small class="text-success">
                                                        <strong>Rp <?php echo number_format($checkout['total_amount'], 0, ',', '.'); ?></strong>
                                                    </small>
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
                <div class="card" data-aos="fade-left" data-aos-delay="400">
                    <div class="card-header">
                        <h5 class="mb-0">
                            <i class="fas fa-question-circle me-2"></i>Panduan Check-out
                        </h5>
                    </div>
                    <div class="card-body">
                        <ol class="list-unstyled">
                            <li class="mb-2">
                                <i class="fas fa-search text-primary me-2"></i>
                                <small>Cari booking tamu yang akan check-out</small>
                            </li>
                            <li class="mb-2">
                                <i class="fas fa-calculator text-info me-2"></i>
                                <small>Periksa rincian tagihan dan total pembayaran</small>
                            </li>
                            <li class="mb-2">
                                <i class="fas fa-credit-card text-warning me-2"></i>
                                <small>Pilih metode pembayaran yang sesuai</small>
                            </li>
                            <li class="mb-2">
                                <i class="fas fa-check text-success me-2"></i>
                                <small>Proses check-out dan terima pembayaran</small>
                            </li>
                        </ol>
                        
                        <hr>
                        
                        <h6 class="text-muted mb-2">Status Booking yang Valid:</h6>
                        <ul class="list-unstyled">
                            <li><span class="status-badge status-checked-in">Checked-in</span> - Siap check-out</li>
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

        // Payment method selection
        function selectPayment(method) {
            // Remove selected class from all methods
            document.querySelectorAll('.payment-method').forEach(function(el) {
                el.classList.remove('selected');
            });
            
            // Add selected class to clicked method
            event.currentTarget.classList.add('selected');
            
            // Set hidden input value
            document.getElementById('payment_method').value = method;
        }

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

        // Set minimum date for checkout (today)
        document.getElementById('checkout_date')?.setAttribute('min', new Date().toISOString().split('T')[0]);

        // Auto-focus on booking number input
        document.getElementById('booking_number')?.focus();

        // Confirmation for checkout process
        document.querySelector('form[action=""]')?.addEventListener('submit', function(e) {
            if (this.querySelector('input[name="action"]').value === 'checkout') {
                const total = '<?php echo isset($bill_calculation) ? number_format($bill_calculation['total_amount'], 0, ',', '.') : '0'; ?>';
                if (!confirm(`Apakah Anda yakin ingin memproses check-out dengan total pembayaran Rp ${total}?`)) {
                    e.preventDefault();
                }
            }
        });

        // Auto-refresh bill calculation when date/time changes
        document.getElementById('checkout_date')?.addEventListener('change', function() {
            // Could implement AJAX to recalculate bill in real-time
        });
        
        document.getElementById('checkout_time')?.addEventListener('change', function() {
            // Could implement AJAX to recalculate bill in real-time
        });
    </script>
</body>
</html>
