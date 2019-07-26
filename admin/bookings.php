<?php
/**
 * ============================================================================
 * HOTEL RESERVATION SYSTEM - ADMIN BOOKINGS MANAGEMENT
 * ============================================================================
 * Version: 1.0
 * Date: 2019-07-26
 * Description: Admin interface for managing hotel bookings (view, add, edit, delete)
 * ============================================================================
 */

// Include configuration and start session
require_once '../config.php';

// Check if user is logged in and has admin role
require_auth('admin');

// Handle AJAX requests
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    header('Content-Type: application/json');
    
    switch ($_POST['action']) {
        case 'get_booking':
            echo json_encode(getBookingById($_POST['booking_id']));
            exit;
            
        case 'add_booking':
            echo json_encode(addBooking($_POST));
            exit;
            
        case 'update_booking':
            echo json_encode(updateBooking($_POST));
            exit;
            
        case 'delete_booking':
            echo json_encode(deleteBooking($_POST['booking_id']));
            exit;
            
        case 'update_status':
            echo json_encode(updateBookingStatus($_POST['booking_id'], $_POST['status']));
            exit;
    }
}

// Get filters from URL parameters
$status_filter = $_GET['status'] ?? '';
$date_filter = $_GET['date'] ?? '';
$search_filter = $_GET['search'] ?? '';

// Get bookings list
$bookings = getBookings($status_filter, $date_filter, $search_filter);

// Get statistics
$stats = getBookingStats();

// Get rooms and users for dropdowns
$rooms = getRooms();
$guests = getGuests();

/**
 * Get bookings with filters
 */
function getBookings($status_filter = '', $date_filter = '', $search_filter = '') {
    global $conn;
    
    $sql = "SELECT 
                b.booking_id,
                b.booking_number,
                b.check_in_date,
                b.check_out_date,
                b.num_guests,
                DATEDIFF(b.check_out_date, b.check_in_date) as num_nights,
                b.total_amount,
                b.booking_status,
                b.special_requests,
                b.created_at,
                'online' as booking_source,
                CONCAT(u.first_name, ' ', u.last_name) as guest_name,
                u.email as guest_email,
                u.phone as guest_phone,
                r.room_number,
                rt.type_name as room_type
            FROM bookings b
            JOIN users u ON b.user_id = u.user_id
            JOIN rooms r ON b.room_id = r.room_id
            JOIN room_types rt ON r.type_id = rt.type_id
            WHERE 1=1";
    
    $params = [];
    $types = '';
    
    // Apply filters
    if (!empty($status_filter)) {
        $sql .= " AND b.booking_status = ?";
        $params[] = $status_filter;
        $types .= 's';
    }
    
    if (!empty($date_filter)) {
        $sql .= " AND DATE(b.check_in_date) = ?";
        $params[] = $date_filter;
        $types .= 's';
    }
    
    if (!empty($search_filter)) {
        $sql .= " AND (b.booking_number LIKE ? OR CONCAT(u.first_name, ' ', u.last_name) LIKE ? OR u.email LIKE ? OR r.room_number LIKE ?)";
        $search_param = '%' . $search_filter . '%';
        $params = array_merge($params, [$search_param, $search_param, $search_param, $search_param]);
        $types .= 'ssss';
    }
    
    $sql .= " ORDER BY b.created_at DESC";
    
    $stmt = $conn->prepare($sql);
    if (!empty($params)) {
        $stmt->bind_param($types, ...$params);
    }
    $stmt->execute();
    $result = $stmt->get_result();
    
    return $result->fetch_all(MYSQLI_ASSOC);
}

/**
 * Get booking statistics
 */
function getBookingStats() {
    global $conn;
    
    $stats = [];
    
    // Total bookings
    $result = $conn->query("SELECT COUNT(*) as total FROM bookings");
    $stats['total'] = $result->fetch_assoc()['total'];
    
    // Bookings by status
    $result = $conn->query("SELECT booking_status, COUNT(*) as count FROM bookings GROUP BY booking_status");
    while ($row = $result->fetch_assoc()) {
        $stats['status'][$row['booking_status']] = $row['count'];
    }
    
    // Today's check-ins
    $result = $conn->query("SELECT COUNT(*) as count FROM bookings WHERE check_in_date = CURDATE() AND booking_status IN ('confirmed', 'checked-in')");
    $stats['today_checkins'] = $result->fetch_assoc()['count'];
    
    // Today's check-outs
    $result = $conn->query("SELECT COUNT(*) as count FROM bookings WHERE check_out_date = CURDATE() AND booking_status = 'checked-in'");
    $stats['today_checkouts'] = $result->fetch_assoc()['count'];
    
    // This month's revenue
    $result = $conn->query("SELECT SUM(total_amount) as revenue FROM bookings WHERE MONTH(created_at) = MONTH(CURDATE()) AND YEAR(created_at) = YEAR(CURDATE()) AND booking_status NOT IN ('cancelled', 'no-show')");
    $stats['monthly_revenue'] = $result->fetch_assoc()['revenue'] ?? 0;
    
    return $stats;
}

/**
 * Get available rooms
 */
function getRooms() {
    global $conn;
    
    $sql = "SELECT r.room_id, r.room_number, rt.type_name, rt.base_price
            FROM rooms r
            JOIN room_types rt ON r.type_id = rt.type_id
            WHERE r.status = 'available'
            ORDER BY r.room_number";
    
    $result = $conn->query($sql);
    return $result->fetch_all(MYSQLI_ASSOC);
}

/**
 * Get guest users
 */
function getGuests() {
    global $conn;
    
    $sql = "SELECT user_id, CONCAT(first_name, ' ', last_name) as full_name, email
            FROM users 
            WHERE role = 'guest' AND is_active = 1
            ORDER BY first_name, last_name";
    
    $result = $conn->query($sql);
    return $result->fetch_all(MYSQLI_ASSOC);
}

/**
 * Get booking by ID
 */
function getBookingById($booking_id) {
    global $conn;
    
    $stmt = $conn->prepare("SELECT * FROM bookings WHERE booking_id = ?");
    $stmt->bind_param("i", $booking_id);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result->num_rows > 0) {
        return ['success' => true, 'data' => $result->fetch_assoc()];
    }
    
    return ['success' => false, 'message' => 'Booking not found'];
}

/**
 * Add new booking
 */
function addBooking($data) {
    global $conn;
    
    try {
        // Validate required fields
        $required_fields = ['user_id', 'room_id', 'check_in_date', 'check_out_date', 'num_guests'];
        foreach ($required_fields as $field) {
            if (empty($data[$field])) {
                return ['success' => false, 'message' => "Field $field is required"];
            }
        }
        
        // Validate dates
        $check_in = new DateTime($data['check_in_date']);
        $check_out = new DateTime($data['check_out_date']);
        
        if ($check_out <= $check_in) {
            return ['success' => false, 'message' => 'Check-out date must be after check-in date'];
        }
        
        // Check room availability
        if (!isRoomAvailable($data['room_id'], $data['check_in_date'], $data['check_out_date'])) {
            return ['success' => false, 'message' => 'Room is not available for selected dates'];
        }
        
        // Generate booking number
        $booking_number = generateBookingNumber();
        
        // Calculate total amount based on room price and nights
        $num_nights = $check_out->diff($check_in)->days;
        
        // Get room price
        $room_stmt = $conn->prepare("SELECT rt.base_price FROM rooms r JOIN room_types rt ON r.type_id = rt.type_id WHERE r.room_id = ?");
        $room_stmt->bind_param("i", $data['room_id']);
        $room_stmt->execute();
        $room_result = $room_stmt->get_result();
        $room_price = $room_result->fetch_assoc()['base_price'];
        $room_stmt->close();
        
        $total_amount = $room_price * $num_nights;
        
        // Insert booking
        $stmt = $conn->prepare("
            INSERT INTO bookings (
                booking_number, user_id, room_id, check_in_date, check_out_date, 
                num_guests, total_amount, booking_status, special_requests
            ) VALUES (?, ?, ?, ?, ?, ?, ?, 'confirmed', ?)
        ");
        
        $stmt->bind_param(
            "siissids",
            $booking_number,
            $data['user_id'],
            $data['room_id'],
            $data['check_in_date'],
            $data['check_out_date'],
            $data['num_guests'],
            $total_amount,
            $data['special_requests'] ?? ''
        );
        
        if ($stmt->execute()) {
            $booking_id = $conn->insert_id;
            
            // Log activity
            log_activity('CREATE', "Created booking #{$booking_number}", 'bookings', $booking_id);
            
            return ['success' => true, 'message' => 'Booking created successfully', 'booking_id' => $booking_id];
        }
        
        return ['success' => false, 'message' => 'Failed to create booking'];
        
    } catch (Exception $e) {
        return ['success' => false, 'message' => 'Error: ' . $e->getMessage()];
    }
}

/**
 * Update booking
 */
function updateBooking($data) {
    global $conn;
    
    try {
        $booking_id = $data['booking_id'];
        
        // Get current booking
        $stmt = $conn->prepare("SELECT * FROM bookings WHERE booking_id = ?");
        $stmt->bind_param("i", $booking_id);
        $stmt->execute();
        $current = $stmt->get_result()->fetch_assoc();
        
        if (!$current) {
            return ['success' => false, 'message' => 'Booking not found'];
        }
        
        // Validate dates if changed
        if ($data['check_in_date'] !== $current['check_in_date'] || $data['check_out_date'] !== $current['check_out_date']) {
            $check_in = new DateTime($data['check_in_date']);
            $check_out = new DateTime($data['check_out_date']);
            
            if ($check_out <= $check_in) {
                return ['success' => false, 'message' => 'Check-out date must be after check-in date'];
            }
            
            // Check room availability (excluding current booking)
            if (!isRoomAvailable($data['room_id'], $data['check_in_date'], $data['check_out_date'], $booking_id)) {
                return ['success' => false, 'message' => 'Room is not available for selected dates'];
            }
        }
        
        // Calculate total amount
        $check_in = new DateTime($data['check_in_date']);
        $check_out = new DateTime($data['check_out_date']);
        $num_nights = $check_out->diff($check_in)->days;
        $total_amount = $data['room_rate'] * $num_nights;
        
        // Update booking
        $stmt = $conn->prepare("
            UPDATE bookings SET 
                user_id = ?, room_id = ?, check_in_date = ?, check_out_date = ?, 
                num_guests = ?, room_rate = ?, total_amount = ?, special_requests = ?
            WHERE booking_id = ?
        ");
        
        $stmt->bind_param(
            "iississdi",
            $data['user_id'],
            $data['room_id'],
            $data['check_in_date'],
            $data['check_out_date'],
            $data['num_guests'],
            $data['room_rate'],
            $total_amount,
            $data['special_requests'] ?? '',
            $booking_id
        );
        
        if ($stmt->execute()) {
            // Log activity
            log_activity('UPDATE', "Updated booking #{$current['booking_number']}", 'bookings', $booking_id);
            
            return ['success' => true, 'message' => 'Booking updated successfully'];
        }
        
        return ['success' => false, 'message' => 'Failed to update booking'];
        
    } catch (Exception $e) {
        return ['success' => false, 'message' => 'Error: ' . $e->getMessage()];
    }
}

/**
 * Delete booking
 */
function deleteBooking($booking_id) {
    global $conn;
    
    try {
        // Get booking details for logging
        $stmt = $conn->prepare("SELECT booking_number, booking_status FROM bookings WHERE booking_id = ?");
        $stmt->bind_param("i", $booking_id);
        $stmt->execute();
        $booking = $stmt->get_result()->fetch_assoc();
        
        if (!$booking) {
            return ['success' => false, 'message' => 'Booking not found'];
        }
        
        // Check if booking can be deleted
        if (in_array($booking['booking_status'], ['checked-in', 'checked-out'])) {
            return ['success' => false, 'message' => 'Cannot delete booking that has been checked in or out'];
        }
        
        // Delete related records first (payments, check-in/out)
        $conn->query("DELETE FROM payments WHERE booking_id = $booking_id");
        $conn->query("DELETE FROM check_in_out WHERE booking_id = $booking_id");
        
        // Delete booking
        $stmt = $conn->prepare("DELETE FROM bookings WHERE booking_id = ?");
        $stmt->bind_param("i", $booking_id);
        
        if ($stmt->execute()) {
            // Log activity
            log_activity('DELETE', "Deleted booking #{$booking['booking_number']}", 'bookings', $booking_id);
            
            return ['success' => true, 'message' => 'Booking deleted successfully'];
        }
        
        return ['success' => false, 'message' => 'Failed to delete booking'];
        
    } catch (Exception $e) {
        return ['success' => false, 'message' => 'Error: ' . $e->getMessage()];
    }
}

/**
 * Update booking status
 */
function updateBookingStatus($booking_id, $status) {
    global $conn;
    
    try {
        $valid_statuses = ['pending', 'confirmed', 'checked-in', 'checked-out', 'cancelled', 'no-show'];
        
        if (!in_array($status, $valid_statuses)) {
            return ['success' => false, 'message' => 'Invalid status'];
        }
        
        // Get current booking
        $stmt = $conn->prepare("SELECT booking_number, booking_status FROM bookings WHERE booking_id = ?");
        $stmt->bind_param("i", $booking_id);
        $stmt->execute();
        $booking = $stmt->get_result()->fetch_assoc();
        
        if (!$booking) {
            return ['success' => false, 'message' => 'Booking not found'];
        }
        
        // Update status
        $stmt = $conn->prepare("UPDATE bookings SET booking_status = ? WHERE booking_id = ?");
        $stmt->bind_param("si", $status, $booking_id);
        
        if ($stmt->execute()) {
            // Log activity
            log_activity('UPDATE', "Changed booking #{$booking['booking_number']} status from {$booking['booking_status']} to {$status}", 'bookings', $booking_id);
            
            return ['success' => true, 'message' => 'Booking status updated successfully'];
        }
        
        return ['success' => false, 'message' => 'Failed to update booking status'];
        
    } catch (Exception $e) {
        return ['success' => false, 'message' => 'Error: ' . $e->getMessage()];
    }
}

/**
 * Check if room is available for given dates
 */
function isRoomAvailable($room_id, $check_in, $check_out, $exclude_booking_id = null) {
    global $conn;
    
    $sql = "SELECT COUNT(*) as count FROM bookings 
            WHERE room_id = ? 
            AND booking_status NOT IN ('cancelled', 'no-show')
            AND (
                (check_in_date <= ? AND check_out_date > ?) OR
                (check_in_date < ? AND check_out_date >= ?) OR
                (check_in_date >= ? AND check_out_date <= ?)
            )";
    
    $params = [$room_id, $check_in, $check_in, $check_out, $check_out, $check_in, $check_out];
    $types = 'issssss';
    
    if ($exclude_booking_id) {
        $sql .= " AND booking_id != ?";
        $params[] = $exclude_booking_id;
        $types .= 'i';
    }
    
    $stmt = $conn->prepare($sql);
    $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $result = $stmt->get_result();
    
    return $result->fetch_assoc()['count'] == 0;
}

/**
 * Generate unique booking number
 */
function generateBookingNumber() {
    return 'BK' . date('Ymd') . str_pad(rand(1, 9999), 4, '0', STR_PAD_LEFT);
}

?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Kelola Pemesanan - <?php echo APP_NAME; ?></title>
    
    <!-- Bootstrap CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- Font Awesome -->
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <!-- DataTables CSS -->
    <link href="https://cdn.datatables.net/1.12.1/css/dataTables.bootstrap5.min.css" rel="stylesheet">
    <!-- Custom CSS -->
    <link href="../assets/css/style.css" rel="stylesheet">
    
    <style>
        .stats-card {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            border: none;
        }
        .stats-card.success {
            background: linear-gradient(135deg, #11998e 0%, #38ef7d 100%);
        }
        .stats-card.warning {
            background: linear-gradient(135deg, #fcb045 0%, #fd1d1d 100%);
        }
        .stats-card.info {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
        }
        .status-badge {
            font-size: 0.75rem;
            padding: 0.25rem 0.5rem;
        }
        .booking-actions {
            white-space: nowrap;
        }
        .booking-actions .btn {
            padding: 0.25rem 0.5rem;
            margin: 0 0.125rem;
        }
    </style>
</head>
<body>
    <?php include '../includes/header.php'; ?>
    <?php include '../includes/navbar.php'; ?>
    
    <div class="container-fluid py-4">
        <!-- Page Header -->
        <div class="row mb-4">
            <div class="col-12">
                <div class="d-flex justify-content-between align-items-center">
                    <div>
                        <h1 class="h3 mb-0">Kelola Pemesanan</h1>
                        <p class="text-muted">Manajemen pemesanan hotel</p>
                    </div>
                    <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#bookingModal">
                        <i class="fas fa-plus me-2"></i>Tambah Pemesanan
                    </button>
                </div>
            </div>
        </div>
        
        <!-- Statistics Cards -->
        <div class="row mb-4">
            <div class="col-md-3">
                <div class="card stats-card">
                    <div class="card-body">
                        <div class="d-flex justify-content-between align-items-center">
                            <div>
                                <h6 class="card-title">Total Pemesanan</h6>
                                <h3 class="mb-0"><?php echo number_format($stats['total']); ?></h3>
                            </div>
                            <i class="fas fa-calendar-check fa-2x opacity-50"></i>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="card stats-card success">
                    <div class="card-body">
                        <div class="d-flex justify-content-between align-items-center">
                            <div>
                                <h6 class="card-title">Check-in Hari Ini</h6>
                                <h3 class="mb-0"><?php echo $stats['today_checkins']; ?></h3>
                            </div>
                            <i class="fas fa-sign-in-alt fa-2x opacity-50"></i>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="card stats-card warning">
                    <div class="card-body">
                        <div class="d-flex justify-content-between align-items-center">
                            <div>
                                <h6 class="card-title">Check-out Hari Ini</h6>
                                <h3 class="mb-0"><?php echo $stats['today_checkouts']; ?></h3>
                            </div>
                            <i class="fas fa-sign-out-alt fa-2x opacity-50"></i>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="card stats-card info">
                    <div class="card-body">
                        <div class="d-flex justify-content-between align-items-center">
                            <div>
                                <h6 class="card-title">Pendapatan Bulan Ini</h6>
                                <h3 class="mb-0"><?php echo format_currency($stats['monthly_revenue']); ?></h3>
                            </div>
                            <i class="fas fa-money-bill-wave fa-2x opacity-50"></i>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        
        <!-- Filter Section -->
        <div class="row mb-4">
            <div class="col-12">
                <div class="card">
                    <div class="card-body">
                        <form method="GET" class="row g-3">
                            <div class="col-md-3">
                                <label for="status" class="form-label">Status</label>
                                <select class="form-select" name="status" id="status">
                                    <option value="">Semua Status</option>
                                    <option value="pending" <?php echo $status_filter === 'pending' ? 'selected' : ''; ?>>Pending</option>
                                    <option value="confirmed" <?php echo $status_filter === 'confirmed' ? 'selected' : ''; ?>>Confirmed</option>
                                    <option value="checked-in" <?php echo $status_filter === 'checked-in' ? 'selected' : ''; ?>>Checked In</option>
                                    <option value="checked-out" <?php echo $status_filter === 'checked-out' ? 'selected' : ''; ?>>Checked Out</option>
                                    <option value="cancelled" <?php echo $status_filter === 'cancelled' ? 'selected' : ''; ?>>Cancelled</option>
                                    <option value="no-show" <?php echo $status_filter === 'no-show' ? 'selected' : ''; ?>>No Show</option>
                                </select>
                            </div>
                            <div class="col-md-3">
                                <label for="date" class="form-label">Tanggal Check-in</label>
                                <input type="date" class="form-control" name="date" id="date" value="<?php echo htmlspecialchars($date_filter); ?>">
                            </div>
                            <div class="col-md-4">
                                <label for="search" class="form-label">Pencarian</label>
                                <input type="text" class="form-control" name="search" id="search" 
                                       placeholder="Nomor booking, nama tamu, email, kamar..." 
                                       value="<?php echo htmlspecialchars($search_filter); ?>">
                            </div>
                            <div class="col-md-2">
                                <label class="form-label d-block">&nbsp;</label>
                                <button type="submit" class="btn btn-primary w-100">
                                    <i class="fas fa-search me-1"></i>Filter
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </div>
        
        <!-- Bookings Table -->
        <div class="row">
            <div class="col-12">
                <div class="card">
                    <div class="card-header">
                        <h5 class="card-title mb-0">Daftar Pemesanan</h5>
                    </div>
                    <div class="card-body">
                        <div class="table-responsive">
                            <table id="bookingsTable" class="table table-striped table-hover">
                                <thead>
                                    <tr>
                                        <th>No. Booking</th>
                                        <th>Tamu</th>
                                        <th>Kamar</th>
                                        <th>Check-in</th>
                                        <th>Check-out</th>
                                        <th>Malam</th>
                                        <th>Tamu</th>
                                        <th>Total</th>
                                        <th>Status</th>
                                        <th>Sumber</th>
                                        <th>Aksi</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($bookings as $booking): ?>
                                    <tr>
                                        <td>
                                            <strong><?php echo htmlspecialchars($booking['booking_number']); ?></strong>
                                            <br><small class="text-muted"><?php echo format_date($booking['created_at'], 'd/m/Y H:i'); ?></small>
                                        </td>
                                        <td>
                                            <strong><?php echo htmlspecialchars($booking['guest_name']); ?></strong>
                                            <br><small class="text-muted"><?php echo htmlspecialchars($booking['guest_email']); ?></small>
                                            <?php if ($booking['guest_phone']): ?>
                                                <br><small class="text-muted"><?php echo htmlspecialchars($booking['guest_phone']); ?></small>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <strong><?php echo htmlspecialchars($booking['room_number']); ?></strong>
                                            <br><small class="text-muted"><?php echo htmlspecialchars($booking['room_type']); ?></small>
                                        </td>
                                        <td><?php echo format_date($booking['check_in_date'], 'd/m/Y'); ?></td>
                                        <td><?php echo format_date($booking['check_out_date'], 'd/m/Y'); ?></td>
                                        <td><?php echo $booking['num_nights']; ?></td>
                                        <td><?php echo $booking['num_guests']; ?></td>
                                        <td><?php echo format_currency($booking['total_amount']); ?></td>
                                        <td><?php echo get_status_badge($booking['booking_status']); ?></td>
                                        <td>
                                            <span class="badge bg-light text-dark">
                                                <?php echo ucfirst($booking['booking_source'] ?? 'online'); ?>
                                            </span>
                                        </td>
                                        <td>
                                            <div class="booking-actions">
                                                <button type="button" class="btn btn-sm btn-info" 
                                                        onclick="viewBooking(<?php echo $booking['booking_id']; ?>)" 
                                                        title="Lihat Detail">
                                                    <i class="fas fa-eye"></i>
                                                </button>
                                                <button type="button" class="btn btn-sm btn-warning" 
                                                        onclick="editBooking(<?php echo $booking['booking_id']; ?>)" 
                                                        title="Edit">
                                                    <i class="fas fa-edit"></i>
                                                </button>
                                                <div class="btn-group">
                                                    <button type="button" class="btn btn-sm btn-secondary dropdown-toggle" 
                                                            data-bs-toggle="dropdown" title="Ubah Status">
                                                        <i class="fas fa-cog"></i>
                                                    </button>
                                                    <ul class="dropdown-menu">
                                                        <li><a class="dropdown-item" href="#" onclick="changeStatus(<?php echo $booking['booking_id']; ?>, 'pending')">Pending</a></li>
                                                        <li><a class="dropdown-item" href="#" onclick="changeStatus(<?php echo $booking['booking_id']; ?>, 'confirmed')">Confirmed</a></li>
                                                        <li><a class="dropdown-item" href="#" onclick="changeStatus(<?php echo $booking['booking_id']; ?>, 'checked-in')">Checked In</a></li>
                                                        <li><a class="dropdown-item" href="#" onclick="changeStatus(<?php echo $booking['booking_id']; ?>, 'checked-out')">Checked Out</a></li>
                                                        <li><hr class="dropdown-divider"></li>
                                                        <li><a class="dropdown-item" href="#" onclick="changeStatus(<?php echo $booking['booking_id']; ?>, 'cancelled')">Cancelled</a></li>
                                                        <li><a class="dropdown-item" href="#" onclick="changeStatus(<?php echo $booking['booking_id']; ?>, 'no-show')">No Show</a></li>
                                                    </ul>
                                                </div>
                                                <?php if (!in_array($booking['booking_status'], ['checked-in', 'checked-out'])): ?>
                                                <button type="button" class="btn btn-sm btn-danger" 
                                                        onclick="deleteBooking(<?php echo $booking['booking_id']; ?>)" 
                                                        title="Hapus">
                                                    <i class="fas fa-trash"></i>
                                                </button>
                                                <?php endif; ?>
                                            </div>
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
    </div>
    
    <!-- Booking Modal -->
    <div class="modal fade" id="bookingModal" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Tambah Pemesanan</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <form id="bookingForm">
                        <input type="hidden" id="booking_id" name="booking_id">
                        <input type="hidden" id="form_action" name="action" value="add_booking">
                        
                        <div class="row g-3">
                            <div class="col-md-6">
                                <label for="user_id" class="form-label">Tamu *</label>
                                <select class="form-select" id="user_id" name="user_id" required>
                                    <option value="">Pilih Tamu</option>
                                    <?php foreach ($guests as $guest): ?>
                                    <option value="<?php echo $guest['user_id']; ?>">
                                        <?php echo htmlspecialchars($guest['full_name'] . ' - ' . $guest['email']); ?>
                                    </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-md-6">
                                <label for="room_id" class="form-label">Kamar *</label>
                                <select class="form-select" id="room_id" name="room_id" required>
                                    <option value="">Pilih Kamar</option>
                                    <?php foreach ($rooms as $room): ?>
                                    <option value="<?php echo $room['room_id']; ?>" data-price="<?php echo $room['base_price']; ?>">
                                        <?php echo htmlspecialchars($room['room_number'] . ' - ' . $room['type_name'] . ' (' . format_currency($room['base_price']) . '/malam)'); ?>
                                    </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-md-6">
                                <label for="check_in_date" class="form-label">Tanggal Check-in *</label>
                                <input type="date" class="form-control" id="check_in_date" name="check_in_date" required>
                            </div>
                            <div class="col-md-6">
                                <label for="check_out_date" class="form-label">Tanggal Check-out *</label>
                                <input type="date" class="form-control" id="check_out_date" name="check_out_date" required>
                            </div>
                            <div class="col-md-6">
                                <label for="num_guests" class="form-label">Jumlah Tamu *</label>
                                <input type="number" class="form-control" id="num_guests" name="num_guests" min="1" max="10" required>
                            </div>
                            <div class="col-md-6">
                                <label for="room_rate" class="form-label">Tarif per Malam *</label>
                                <input type="number" class="form-control" id="room_rate" name="room_rate" step="0.01" min="0" required>
                            </div>
                            <div class="col-12">
                                <label for="special_requests" class="form-label">Permintaan Khusus</label>
                                <textarea class="form-control" id="special_requests" name="special_requests" rows="3"></textarea>
                            </div>
                        </div>
                    </form>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
                    <button type="button" class="btn btn-primary" onclick="saveBooking()">Simpan</button>
                </div>
            </div>
        </div>
    </div>
    
    <!-- View Booking Modal -->
    <div class="modal fade" id="viewBookingModal" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Detail Pemesanan</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body" id="viewBookingContent">
                    <!-- Content will be loaded here -->
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Tutup</button>
                </div>
            </div>
        </div>
    </div>
    
    <?php include '../includes/footer.php'; ?>
    
    <!-- Scripts -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script src="https://cdn.datatables.net/1.12.1/js/jquery.dataTables.min.js"></script>
    <script src="https://cdn.datatables.net/1.12.1/js/dataTables.bootstrap5.min.js"></script>
    <script src="../assets/js/main.js"></script>
    <script src="../assets/js/admin.js"></script>
    
    <script>
        // Initialize DataTable
        $(document).ready(function() {
            $('#bookingsTable').DataTable({
                responsive: true,
                pageLength: 25,
                order: [[0, 'desc']],
                language: {
                    url: 'https://cdn.datatables.net/plug-ins/1.12.1/i18n/id.json'
                }
            });
            
            // Set minimum dates
            const today = new Date().toISOString().split('T')[0];
            document.getElementById('check_in_date').min = today;
            
            // Update room rate when room selection changes
            document.getElementById('room_id').addEventListener('change', function() {
                const selectedOption = this.options[this.selectedIndex];
                const price = selectedOption.getAttribute('data-price');
                if (price) {
                    document.getElementById('room_rate').value = price;
                }
            });
            
            // Update checkout date minimum when checkin date changes
            document.getElementById('check_in_date').addEventListener('change', function() {
                const checkinDate = new Date(this.value);
                checkinDate.setDate(checkinDate.getDate() + 1);
                document.getElementById('check_out_date').min = checkinDate.toISOString().split('T')[0];
            });
        });
        
        // View booking details
        function viewBooking(bookingId) {
            $.post('', {
                action: 'get_booking',
                booking_id: bookingId
            }, function(response) {
                if (response.success) {
                    const booking = response.data;
                    const content = `
                        <div class="row">
                            <div class="col-md-6">
                                <h6>Informasi Pemesanan</h6>
                                <table class="table table-sm">
                                    <tr><th>Nomor Booking:</th><td>${booking.booking_number}</td></tr>
                                    <tr><th>Status:</th><td>${getStatusBadge(booking.booking_status)}</td></tr>
                                    <tr><th>Sumber:</th><td>${booking.booking_source}</td></tr>
                                    <tr><th>Tanggal Dibuat:</th><td>${formatDateTime(booking.created_at)}</td></tr>
                                </table>
                            </div>
                            <div class="col-md-6">
                                <h6>Detail Menginap</h6>
                                <table class="table table-sm">
                                    <tr><th>Check-in:</th><td>${formatDate(booking.check_in_date)}</td></tr>
                                    <tr><th>Check-out:</th><td>${formatDate(booking.check_out_date)}</td></tr>
                                    <tr><th>Jumlah Malam:</th><td>${booking.num_nights}</td></tr>
                                    <tr><th>Jumlah Tamu:</th><td>${booking.num_guests}</td></tr>
                                </table>
                            </div>
                            <div class="col-12">
                                <h6>Rincian Biaya</h6>
                                <table class="table table-sm">
                                    <tr><th>Tarif per Malam:</th><td>${formatCurrency(booking.room_rate)}</td></tr>
                                    <tr><th>Total Malam:</th><td>${booking.num_nights}</td></tr>
                                    <tr><th><strong>Total Biaya:</strong></th><td><strong>${formatCurrency(booking.total_amount)}</strong></td></tr>
                                </table>
                            </div>
                            ${booking.special_requests ? `
                            <div class="col-12">
                                <h6>Permintaan Khusus</h6>
                                <p>${booking.special_requests}</p>
                            </div>
                            ` : ''}
                        </div>
                    `;
                    document.getElementById('viewBookingContent').innerHTML = content;
                    $('#viewBookingModal').modal('show');
                } else {
                    showNotification('error', response.message);
                }
            }, 'json');
        }
        
        // Edit booking
        function editBooking(bookingId) {
            $.post('', {
                action: 'get_booking',
                booking_id: bookingId
            }, function(response) {
                if (response.success) {
                    const booking = response.data;
                    document.getElementById('booking_id').value = booking.booking_id;
                    document.getElementById('form_action').value = 'update_booking';
                    document.getElementById('user_id').value = booking.user_id;
                    document.getElementById('room_id').value = booking.room_id;
                    document.getElementById('check_in_date').value = booking.check_in_date;
                    document.getElementById('check_out_date').value = booking.check_out_date;
                    document.getElementById('num_guests').value = booking.num_guests;
                    document.getElementById('room_rate').value = booking.room_rate;
                    document.getElementById('special_requests').value = booking.special_requests || '';
                    
                    document.querySelector('#bookingModal .modal-title').textContent = 'Edit Pemesanan';
                    $('#bookingModal').modal('show');
                } else {
                    showNotification('error', response.message);
                }
            }, 'json');
        }
        
        // Save booking
        function saveBooking() {
            const form = document.getElementById('bookingForm');
            const formData = new FormData(form);
            
            $.post('', Object.fromEntries(formData), function(response) {
                if (response.success) {
                    showNotification('success', response.message);
                    $('#bookingModal').modal('hide');
                    setTimeout(() => location.reload(), 1500);
                } else {
                    showNotification('error', response.message);
                }
            }, 'json');
        }
        
        // Change booking status
        function changeStatus(bookingId, status) {
            if (confirm(`Apakah Anda yakin ingin mengubah status menjadi ${status}?`)) {
                $.post('', {
                    action: 'update_status',
                    booking_id: bookingId,
                    status: status
                }, function(response) {
                    if (response.success) {
                        showNotification('success', response.message);
                        setTimeout(() => location.reload(), 1500);
                    } else {
                        showNotification('error', response.message);
                    }
                }, 'json');
            }
        }
        
        // Delete booking
        function deleteBooking(bookingId) {
            if (confirm('Apakah Anda yakin ingin menghapus pemesanan ini? Tindakan ini tidak dapat dibatalkan.')) {
                $.post('', {
                    action: 'delete_booking',
                    booking_id: bookingId
                }, function(response) {
                    if (response.success) {
                        showNotification('success', response.message);
                        setTimeout(() => location.reload(), 1500);
                    } else {
                        showNotification('error', response.message);
                    }
                }, 'json');
            }
        }
        
        // Reset form when modal is hidden
        $('#bookingModal').on('hidden.bs.modal', function() {
            document.getElementById('bookingForm').reset();
            document.getElementById('booking_id').value = '';
            document.getElementById('form_action').value = 'add_booking';
            document.querySelector('#bookingModal .modal-title').textContent = 'Tambah Pemesanan';
        });
        
        // Helper functions
        function getStatusBadge(status) {
            const badges = {
                'pending': '<span class="badge bg-warning">Pending</span>',
                'confirmed': '<span class="badge bg-success">Confirmed</span>',
                'checked-in': '<span class="badge bg-primary">Checked In</span>',
                'checked-out': '<span class="badge bg-secondary">Checked Out</span>',
                'cancelled': '<span class="badge bg-danger">Cancelled</span>',
                'no-show': '<span class="badge bg-dark">No Show</span>'
            };
            return badges[status] || `<span class="badge bg-secondary">${status}</span>`;
        }
        
        function formatCurrency(amount) {
            return 'Rp ' + new Intl.NumberFormat('id-ID').format(amount);
        }
        
        function formatDate(dateString) {
            return new Date(dateString).toLocaleDateString('id-ID');
        }
        
        function formatDateTime(dateString) {
            return new Date(dateString).toLocaleString('id-ID');
        }
    </script>
</body>
</html>
