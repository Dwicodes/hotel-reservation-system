<?php
/**
 * ============================================================================
 * HOTEL RESERVATION SYSTEM - ADMIN ROOMS MANAGEMENT
 * ============================================================================
 * Version: 1.0
 * Date: 2019-07-26
 * Description: CRUD operations for room management
 * ============================================================================
 */

// Include configuration
require_once '../config.php';

// Check if user is logged in and has admin role
require_auth('admin');

// Initialize variables
$error_message = '';
$success_message = '';
$action = $_GET['action'] ?? '';
$room_id = $_GET['id'] ?? '';

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    
    // Verify CSRF token
    if (!verify_csrf_token($_POST['csrf_token'] ?? '')) {
        $error_message = 'Invalid security token. Please try again.';
    } else {
        switch ($action) {
            case 'add':
                $result = addRoom();
                if ($result['success']) {
                    $success_message = $result['message'];
                } else {
                    $error_message = $result['message'];
                }
                break;
                
            case 'edit':
                $result = editRoom();
                if ($result['success']) {
                    $success_message = $result['message'];
                } else {
                    $error_message = $result['message'];
                }
                break;
                
            case 'delete':
                $result = deleteRoom();
                if ($result['success']) {
                    $success_message = $result['message'];
                } else {
                    $error_message = $result['message'];
                }
                break;
        }
    }
}

// Handle GET actions
if ($_SERVER['REQUEST_METHOD'] === 'GET' && $action === 'delete' && !empty($room_id)) {
    // For security, we'll show a confirmation instead of direct delete
    $action = 'confirm_delete';
}

/**
 * Add new room
 */
function addRoom() {
    global $conn;
    
    $room_number = sanitize_input($_POST['room_number']);
    $type_id = (int)$_POST['type_id'];
    $floor_number = (int)$_POST['floor_number'];
    $status = sanitize_input($_POST['status']);
    $maintenance_notes = sanitize_input($_POST['maintenance_notes'] ?? '');
    
    // Validate input
    if (empty($room_number)) {
        return ['success' => false, 'message' => 'Nomor kamar tidak boleh kosong.'];
    }
    
    if ($type_id <= 0) {
        return ['success' => false, 'message' => 'Pilih tipe kamar yang valid.'];
    }
    
    if ($floor_number <= 0) {
        return ['success' => false, 'message' => 'Nomor lantai harus lebih dari 0.'];
    }
    
    // Check if room number already exists
    $check_stmt = $conn->prepare("SELECT room_id FROM rooms WHERE room_number = ?");
    $check_stmt->bind_param("s", $room_number);
    $check_stmt->execute();
    $check_result = $check_stmt->get_result();
    
    if ($check_result->num_rows > 0) {
        $check_stmt->close();
        return ['success' => false, 'message' => 'Nomor kamar sudah ada.'];
    }
    $check_stmt->close();
    
    // Insert new room
    $stmt = $conn->prepare("
        INSERT INTO rooms (room_number, type_id, floor, status, description) 
        VALUES (?, ?, ?, ?, ?)
    ");
    $stmt->bind_param("siiss", $room_number, $type_id, $floor_number, $status, $maintenance_notes);
    
    if ($stmt->execute()) {
        $room_id = $conn->insert_id;
        $stmt->close();
        
        // Log activity
        log_activity('create', "Created new room: $room_number", 'rooms', $room_id);
        
        return ['success' => true, 'message' => "Kamar $room_number berhasil ditambahkan."];
    } else {
        $stmt->close();
        return ['success' => false, 'message' => 'Gagal menambahkan kamar: ' . $conn->error];
    }
}

/**
 * Edit existing room
 */
function editRoom() {
    global $conn;
    
    $room_id = (int)$_POST['room_id'];
    $room_number = sanitize_input($_POST['room_number']);
    $type_id = (int)$_POST['type_id'];
    $floor_number = (int)$_POST['floor_number'];
    $status = sanitize_input($_POST['status']);
    $maintenance_notes = sanitize_input($_POST['maintenance_notes'] ?? '');
    
    // Validate input
    if ($room_id <= 0) {
        return ['success' => false, 'message' => 'ID kamar tidak valid.'];
    }
    
    if (empty($room_number)) {
        return ['success' => false, 'message' => 'Nomor kamar tidak boleh kosong.'];
    }
    
    // Check if room number already exists (excluding current room)
    $check_stmt = $conn->prepare("SELECT room_id FROM rooms WHERE room_number = ? AND room_id != ?");
    $check_stmt->bind_param("si", $room_number, $room_id);
    $check_stmt->execute();
    $check_result = $check_stmt->get_result();
    
    if ($check_result->num_rows > 0) {
        $check_stmt->close();
        return ['success' => false, 'message' => 'Nomor kamar sudah digunakan oleh kamar lain.'];
    }
    $check_stmt->close();
    
    // Update room
    $stmt = $conn->prepare("
        UPDATE rooms 
        SET room_number = ?, type_id = ?, floor = ?, status = ?, description = ?, updated_at = NOW()
        WHERE room_id = ?
    ");
    $stmt->bind_param("siissi", $room_number, $type_id, $floor_number, $status, $maintenance_notes, $room_id);
    
    if ($stmt->execute()) {
        $stmt->close();
        
        // Log activity
        log_activity('update', "Updated room: $room_number", 'rooms', $room_id);
        
        return ['success' => true, 'message' => "Kamar $room_number berhasil diperbarui."];
    } else {
        $stmt->close();
        return ['success' => false, 'message' => 'Gagal memperbarui kamar: ' . $conn->error];
    }
}

/**
 * Delete room
 */
function deleteRoom() {
    global $conn;
    
    $room_id = (int)$_POST['room_id'];
    
    if ($room_id <= 0) {
        return ['success' => false, 'message' => 'ID kamar tidak valid.'];
    }
    
    // Check if room has active bookings
    $check_stmt = $conn->prepare("
        SELECT COUNT(*) as booking_count 
        FROM bookings 
        WHERE room_id = ? AND booking_status IN ('pending', 'confirmed', 'checked-in')
    ");
    $check_stmt->bind_param("i", $room_id);
    $check_stmt->execute();
    $check_result = $check_stmt->get_result();
    $booking_data = $check_result->fetch_assoc();
    $check_stmt->close();
    
    if ($booking_data['booking_count'] > 0) {
        return ['success' => false, 'message' => 'Tidak dapat menghapus kamar yang memiliki booking aktif.'];
    }
    
    // Get room info for logging
    $info_stmt = $conn->prepare("SELECT room_number FROM rooms WHERE room_id = ?");
    $info_stmt->bind_param("i", $room_id);
    $info_stmt->execute();
    $info_result = $info_stmt->get_result();
    $room_info = $info_result->fetch_assoc();
    $info_stmt->close();
    
    if (!$room_info) {
        return ['success' => false, 'message' => 'Kamar tidak ditemukan.'];
    }
    
    // Delete room
    $stmt = $conn->prepare("DELETE FROM rooms WHERE room_id = ?");
    $stmt->bind_param("i", $room_id);
    
    if ($stmt->execute()) {
        $stmt->close();
        
        // Log activity
        log_activity('delete', "Deleted room: {$room_info['room_number']}", 'rooms', $room_id);
        
        return ['success' => true, 'message' => "Kamar {$room_info['room_number']} berhasil dihapus."];
    } else {
        $stmt->close();
        return ['success' => false, 'message' => 'Gagal menghapus kamar: ' . $conn->error];
    }
}

/**
 * Get room data for editing
 */
function getRoomData($room_id) {
    global $conn;
    
    $stmt = $conn->prepare("
        SELECT r.*, rt.type_name 
        FROM rooms r 
        LEFT JOIN room_types rt ON r.type_id = rt.type_id 
        WHERE r.room_id = ?
    ");
    $stmt->bind_param("i", $room_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $data = $result->fetch_assoc();
    $stmt->close();
    
    return $data;
}

/**
 * Get all room types for dropdown
 */
function getRoomTypes() {
    global $conn;
    
    $result = $conn->query("SELECT type_id, type_name, base_price FROM room_types WHERE is_active = 1 ORDER BY type_name");
    return $result->fetch_all(MYSQLI_ASSOC);
}

/**
 * Get all rooms with pagination
 */
function getRooms($page = 1, $per_page = 10, $search = '') {
    global $conn;
    
    $offset = ($page - 1) * $per_page;
    $search_condition = '';
    $params = [];
    $types = '';
    
    if (!empty($search)) {
        $search_condition = "WHERE (r.room_number LIKE ? OR rt.type_name LIKE ? OR r.status LIKE ?)";
        $search_param = "%$search%";
        $params = [$search_param, $search_param, $search_param];
        $types = 'sss';
    }
    
    // Get total count
    $count_query = "
        SELECT COUNT(*) as total 
        FROM rooms r 
        LEFT JOIN room_types rt ON r.type_id = rt.type_id 
        $search_condition
    ";
    
    if (!empty($params)) {
        $count_stmt = $conn->prepare($count_query);
        $count_stmt->bind_param($types, ...$params);
        $count_stmt->execute();
        $count_result = $count_stmt->get_result();
        $total = $count_result->fetch_assoc()['total'];
        $count_stmt->close();
    } else {
        $count_result = $conn->query($count_query);
        $total = $count_result->fetch_assoc()['total'];
    }
    
    // Get rooms data
    $query = "
        SELECT r.room_id, r.room_number, r.floor, r.status, r.description,
               r.created_at, r.updated_at, rt.type_name, rt.base_price,
               (SELECT COUNT(*) FROM bookings b WHERE b.room_id = r.room_id AND b.booking_status IN ('pending', 'confirmed', 'checked-in')) as active_bookings
        FROM rooms r 
        LEFT JOIN room_types rt ON r.type_id = rt.type_id 
        $search_condition
        ORDER BY r.floor, r.room_number 
        LIMIT ?, ?
    ";
    
    $limit_params = array_merge($params, [$offset, $per_page]);
    $limit_types = $types . 'ii';
    
    $stmt = $conn->prepare($query);
    $stmt->bind_param($limit_types, ...$limit_params);
    $stmt->execute();
    $result = $stmt->get_result();
    $rooms = $result->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    
    return [
        'rooms' => $rooms,
        'total' => $total,
        'pages' => ceil($total / $per_page),
        'current_page' => $page
    ];
}

// Get data for the page
$search = $_GET['search'] ?? '';
$page = max(1, (int)($_GET['page'] ?? 1));
$per_page = 10;

$rooms_data = getRooms($page, $per_page, $search);
$room_types = getRoomTypes();

// Get room data for editing
$edit_room = null;
if ($action === 'edit' && !empty($room_id)) {
    $edit_room = getRoomData($room_id);
    if (!$edit_room) {
        $error_message = 'Kamar tidak ditemukan.';
        $action = '';
    }
}

// Get room data for deletion confirmation
$delete_room = null;
if ($action === 'confirm_delete' && !empty($room_id)) {
    $delete_room = getRoomData($room_id);
    if (!$delete_room) {
        $error_message = 'Kamar tidak ditemukan.';
        $action = '';
    }
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manajemen Kamar - <?php echo APP_NAME; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <style>
        body {
            background-color: #f8f9fa;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }
        
        .main-content {
            margin-left: 0;
            padding: 20px;
        }
        
        .page-header {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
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
            border-radius: 10px;
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.1);
            margin-bottom: 20px;
        }
        
        .card-header {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            border-radius: 10px 10px 0 0 !important;
            font-weight: 600;
        }
        
        .btn-primary {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            border: none;
            border-radius: 8px;
            font-weight: 600;
            transition: all 0.3s ease;
        }
        
        .btn-primary:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(102, 126, 234, 0.4);
        }
        
        .btn-success {
            background: linear-gradient(135deg, #51cf66 0%, #40c057 100%);
            border: none;
            border-radius: 8px;
        }
        
        .btn-warning {
            background: linear-gradient(135deg, #ffd43b 0%, #fab005 100%);
            border: none;
            border-radius: 8px;
            color: #333;
        }
        
        .btn-danger {
            background: linear-gradient(135deg, #ff6b6b 0%, #ee5a52 100%);
            border: none;
            border-radius: 8px;
        }
        
        .table {
            background: white;
            border-radius: 10px;
            overflow: hidden;
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.05);
        }
        
        .table thead th {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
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
        
        .status-out-of-order {
            background-color: #f5c6cb;
            color: #721c24;
        }
        
        .search-box {
            background: white;
            border-radius: 10px;
            padding: 20px;
            margin-bottom: 20px;
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.05);
        }
        
        .form-control, .form-select {
            border-radius: 8px;
            border: 2px solid #e9ecef;
            transition: all 0.3s ease;
        }
        
        .form-control:focus, .form-select:focus {
            border-color: #667eea;
            box-shadow: 0 0 0 0.2rem rgba(102, 126, 234, 0.25);
        }
        
        .pagination {
            justify-content: center;
        }
        
        .pagination .page-link {
            border-radius: 8px;
            margin: 0 2px;
            border: 2px solid #e9ecef;
            color: #667eea;
        }
        
        .pagination .page-link:hover {
            background-color: #667eea;
            border-color: #667eea;
            color: white;
        }
        
        .pagination .page-item.active .page-link {
            background-color: #667eea;
            border-color: #667eea;
        }
        
        .alert {
            border-radius: 10px;
            border: none;
            margin-bottom: 20px;
        }
        
        .modal-content {
            border-radius: 15px;
            border: none;
        }
        
        .modal-header {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            border-radius: 15px 15px 0 0;
        }
        
        .breadcrumb {
            background: none;
            padding: 0;
            margin-bottom: 20px;
        }
        
        .breadcrumb-item a {
            color: #667eea;
            text-decoration: none;
        }
        
        .breadcrumb-item.active {
            color: #6c757d;
        }
    </style>
</head>
<body>
    <div class="main-content">
        <!-- Breadcrumb -->
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb">
                <li class="breadcrumb-item"><a href="dashboard.php"><i class="fas fa-home"></i> Dashboard</a></li>
                <li class="breadcrumb-item active">Manajemen Kamar</li>
            </ol>
        </nav>

        <!-- Page Header -->
        <div class="page-header">
            <div class="d-flex justify-content-between align-items-center">
                <div>
                    <h1><i class="fas fa-bed me-3"></i>Manajemen Kamar</h1>
                    <p>Kelola data kamar hotel dan tipe kamar</p>
                </div>
                <div>
                    <button type="button" class="btn btn-light btn-lg" data-bs-toggle="modal" data-bs-target="#addRoomModal">
                        <i class="fas fa-plus me-2"></i>Tambah Kamar
                    </button>
                </div>
            </div>
        </div>

        <!-- Alerts -->
        <?php if (!empty($error_message)): ?>
            <div class="alert alert-danger alert-dismissible fade show" role="alert">
                <i class="fas fa-exclamation-triangle me-2"></i>
                <?php echo htmlspecialchars($error_message); ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>

        <?php if (!empty($success_message)): ?>
            <div class="alert alert-success alert-dismissible fade show" role="alert">
                <i class="fas fa-check-circle me-2"></i>
                <?php echo htmlspecialchars($success_message); ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>

        <!-- Search and Filter -->
        <div class="search-box">
            <form method="GET" action="">
                <div class="row g-3">
                    <div class="col-md-6">
                        <label for="search" class="form-label">Cari Kamar</label>
                        <input type="text" class="form-control" id="search" name="search" 
                               value="<?php echo htmlspecialchars($search); ?>" 
                               placeholder="Cari nomor kamar, tipe, atau status...">
                    </div>
                    <div class="col-md-6 d-flex align-items-end">
                        <button type="submit" class="btn btn-primary me-2">
                            <i class="fas fa-search me-2"></i>Cari
                        </button>
                        <a href="rooms.php" class="btn btn-outline-secondary">
                            <i class="fas fa-refresh me-2"></i>Reset
                        </a>
                    </div>
                </div>
            </form>
        </div>

        <!-- Rooms Table -->
        <div class="card">
            <div class="card-header">
                <h5 class="mb-0">
                    <i class="fas fa-list me-2"></i>Daftar Kamar 
                    <span class="badge bg-light text-dark ms-2"><?php echo $rooms_data['total']; ?> kamar</span>
                </h5>
            </div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-hover mb-0">
                        <thead>
                            <tr>
                                <th>No</th>
                                <th>Nomor Kamar</th>
                                <th>Tipe Kamar</th>
                                <th>Lantai</th>
                                <th>Status</th>
                                <th>Harga</th>
                                <th>Booking Aktif</th>
                                <th>Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($rooms_data['rooms'])): ?>
                                <tr>
                                    <td colspan="8" class="text-center py-4">
                                        <i class="fas fa-bed fa-3x text-muted mb-3"></i>
                                        <p class="text-muted">Tidak ada data kamar ditemukan.</p>
                                        <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#addRoomModal">
                                            <i class="fas fa-plus me-2"></i>Tambah Kamar Pertama
                                        </button>
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($rooms_data['rooms'] as $index => $room): ?>
                                    <tr>
                                        <td><?php echo ($page - 1) * $per_page + $index + 1; ?></td>
                                        <td>
                                            <strong><?php echo htmlspecialchars($room['room_number']); ?></strong>
                                        </td>
                                        <td><?php echo htmlspecialchars($room['type_name'] ?? 'N/A'); ?></td>
                                        <td>
                                            <i class="fas fa-building me-1"></i>
                                            Lantai <?php echo $room['floor']; ?>
                                        </td>
                                        <td>
                                            <span class="status-badge status-<?php echo $room['status']; ?>">
                                                <?php
                                                $status_labels = [
                                                    'available' => 'Tersedia',
                                                    'occupied' => 'Terisi',
                                                    'maintenance' => 'Maintenance',
                                                    'out-of-order' => 'Rusak'
                                                ];
                                                echo $status_labels[$room['status']] ?? $room['status'];
                                                ?>
                                            </span>
                                        </td>
                                        <td>
                                            <strong><?php echo format_currency($room['base_price'] ?? 0); ?></strong>
                                        </td>
                                        <td>
                                            <?php if ($room['active_bookings'] > 0): ?>
                                                <span class="badge bg-warning text-dark">
                                                    <?php echo $room['active_bookings']; ?> booking
                                                </span>
                                            <?php else: ?>
                                                <span class="badge bg-secondary">Tidak ada</span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <div class="btn-group btn-group-sm" role="group">
                                                <a href="?action=edit&id=<?php echo $room['room_id']; ?>" 
                                                   class="btn btn-warning" title="Edit">
                                                    <i class="fas fa-edit"></i>
                                                </a>
                                                <a href="?action=delete&id=<?php echo $room['room_id']; ?>" 
                                                   class="btn btn-danger" title="Hapus"
                                                   onclick="return confirm('Apakah Anda yakin ingin menghapus kamar <?php echo htmlspecialchars($room['room_number']); ?>?')">
                                                    <i class="fas fa-trash"></i>
                                                </a>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <!-- Pagination -->
        <?php if ($rooms_data['pages'] > 1): ?>
            <nav aria-label="Rooms pagination">
                <ul class="pagination">
                    <?php if ($page > 1): ?>
                        <li class="page-item">
                            <a class="page-link" href="?page=<?php echo $page - 1; ?>&search=<?php echo urlencode($search); ?>">
                                <i class="fas fa-chevron-left"></i>
                            </a>
                        </li>
                    <?php endif; ?>
                    
                    <?php for ($i = max(1, $page - 2); $i <= min($rooms_data['pages'], $page + 2); $i++): ?>
                        <li class="page-item <?php echo $i == $page ? 'active' : ''; ?>">
                            <a class="page-link" href="?page=<?php echo $i; ?>&search=<?php echo urlencode($search); ?>">
                                <?php echo $i; ?>
                            </a>
                        </li>
                    <?php endfor; ?>
                    
                    <?php if ($page < $rooms_data['pages']): ?>
                        <li class="page-item">
                            <a class="page-link" href="?page=<?php echo $page + 1; ?>&search=<?php echo urlencode($search); ?>">
                                <i class="fas fa-chevron-right"></i>
                            </a>
                        </li>
                    <?php endif; ?>
                </ul>
            </nav>
        <?php endif; ?>
    </div>

    <!-- Add Room Modal -->
    <div class="modal fade" id="addRoomModal" tabindex="-1" aria-labelledby="addRoomModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="addRoomModalLabel">
                        <i class="fas fa-plus me-2"></i>Tambah Kamar Baru
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <form method="POST" action="">
                    <div class="modal-body">
                        <input type="hidden" name="action" value="add">
                        <input type="hidden" name="csrf_token" value="<?php echo generate_csrf_token(); ?>">
                        
                        <div class="row g-3">
                            <div class="col-md-6">
                                <label for="room_number" class="form-label">Nomor Kamar *</label>
                                <input type="text" class="form-control" id="room_number" name="room_number" required
                                       placeholder="Contoh: 101, A1, etc.">
                            </div>
                            
                            <div class="col-md-6">
                                <label for="type_id" class="form-label">Tipe Kamar *</label>
                                <select class="form-select" id="type_id" name="type_id" required>
                                    <option value="">Pilih Tipe Kamar</option>
                                    <?php foreach ($room_types as $type): ?>
                                        <option value="<?php echo $type['type_id']; ?>">
                                            <?php echo htmlspecialchars($type['type_name']); ?> 
                                            (<?php echo format_currency($type['base_price']); ?>)
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            
                            <div class="col-md-6">
                                <label for="floor_number" class="form-label">Nomor Lantai *</label>
                                <input type="number" class="form-control" id="floor_number" name="floor_number" 
                                       min="1" max="50" required placeholder="1">
                            </div>
                            
                            <div class="col-md-6">
                                <label for="status" class="form-label">Status *</label>
                                <select class="form-select" id="status" name="status" required>
                                    <option value="available">Tersedia</option>
                                    <option value="maintenance">Maintenance</option>
                                    <option value="out-of-order">Rusak</option>
                                </select>
                            </div>
                            
                            <div class="col-12">
                                <label for="maintenance_notes" class="form-label">Catatan Maintenance</label>
                                <textarea class="form-control" id="maintenance_notes" name="maintenance_notes" 
                                          rows="3" placeholder="Opsional: catatan untuk maintenance atau kondisi khusus"></textarea>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
                        <button type="submit" class="btn btn-primary">
                            <i class="fas fa-save me-2"></i>Simpan Kamar
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Edit Room Modal -->
    <?php if ($action === 'edit' && $edit_room): ?>
    <div class="modal fade show" id="editRoomModal" tabindex="-1" style="display: block;">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">
                        <i class="fas fa-edit me-2"></i>Edit Kamar: <?php echo htmlspecialchars($edit_room['room_number']); ?>
                    </h5>
                    <a href="rooms.php" class="btn-close"></a>
                </div>
                <form method="POST" action="">
                    <div class="modal-body">
                        <input type="hidden" name="action" value="edit">
                        <input type="hidden" name="room_id" value="<?php echo $edit_room['room_id']; ?>">
                        <input type="hidden" name="csrf_token" value="<?php echo generate_csrf_token(); ?>">
                        
                        <div class="row g-3">
                            <div class="col-md-6">
                                <label for="edit_room_number" class="form-label">Nomor Kamar *</label>
                                <input type="text" class="form-control" id="edit_room_number" name="room_number" 
                                       value="<?php echo htmlspecialchars($edit_room['room_number']); ?>" required>
                            </div>
                            
                            <div class="col-md-6">
                                <label for="edit_type_id" class="form-label">Tipe Kamar *</label>
                                <select class="form-select" id="edit_type_id" name="type_id" required>
                                    <option value="">Pilih Tipe Kamar</option>
                                    <?php foreach ($room_types as $type): ?>
                                        <option value="<?php echo $type['type_id']; ?>" 
                                                <?php echo $type['type_id'] == $edit_room['type_id'] ? 'selected' : ''; ?>>
                                            <?php echo htmlspecialchars($type['type_name']); ?> 
                                            (<?php echo format_currency($type['base_price']); ?>)
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            
                            <div class="col-md-6">
                                <label for="edit_floor_number" class="form-label">Nomor Lantai *</label>
                                <input type="number" class="form-control" id="edit_floor_number" name="floor_number" 
                                       value="<?php echo $edit_room['floor']; ?>" min="1" max="50" required>
                            </div>
                            
                            <div class="col-md-6">
                                <label for="edit_status" class="form-label">Status *</label>
                                <select class="form-select" id="edit_status" name="status" required>
                                    <option value="available" <?php echo $edit_room['status'] == 'available' ? 'selected' : ''; ?>>Tersedia</option>
                                    <option value="occupied" <?php echo $edit_room['status'] == 'occupied' ? 'selected' : ''; ?>>Terisi</option>
                                    <option value="maintenance" <?php echo $edit_room['status'] == 'maintenance' ? 'selected' : ''; ?>>Maintenance</option>
                                    <option value="out-of-order" <?php echo $edit_room['status'] == 'out-of-order' ? 'selected' : ''; ?>>Rusak</option>
                                </select>
                            </div>
                            
                            <div class="col-12">
                                <label for="edit_maintenance_notes" class="form-label">Catatan Maintenance</label>
                                <textarea class="form-control" id="edit_maintenance_notes" name="maintenance_notes" 
                                          rows="3"><?php echo htmlspecialchars($edit_room['description'] ?? ''); ?></textarea>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <a href="rooms.php" class="btn btn-secondary">Batal</a>
                        <button type="submit" class="btn btn-primary">
                            <i class="fas fa-save me-2"></i>Update Kamar
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    <div class="modal-backdrop fade show"></div>
    <?php endif; ?>

    <!-- Delete Confirmation Modal -->
    <?php if ($action === 'confirm_delete' && $delete_room): ?>
    <div class="modal fade show" id="deleteRoomModal" tabindex="-1" style="display: block;">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header bg-danger text-white">
                    <h5 class="modal-title">
                        <i class="fas fa-trash me-2"></i>Konfirmasi Hapus Kamar
                    </h5>
                    <a href="rooms.php" class="btn-close btn-close-white"></a>
                </div>
                <form method="POST" action="">
                    <div class="modal-body">
                        <input type="hidden" name="action" value="delete">
                        <input type="hidden" name="room_id" value="<?php echo $delete_room['room_id']; ?>">
                        <input type="hidden" name="csrf_token" value="<?php echo generate_csrf_token(); ?>">
                        
                        <div class="text-center">
                            <i class="fas fa-exclamation-triangle fa-3x text-warning mb-3"></i>
                            <h5>Apakah Anda yakin ingin menghapus kamar ini?</h5>
                            <div class="alert alert-info">
                                <strong>Kamar:</strong> <?php echo htmlspecialchars($delete_room['room_number']); ?><br>
                                <strong>Tipe:</strong> <?php echo htmlspecialchars($delete_room['type_name']); ?><br>
                                <strong>Lantai:</strong> <?php echo $delete_room['floor']; ?>
                            </div>
                            <p class="text-muted">
                                <small>Aksi ini tidak dapat dibatalkan. Pastikan kamar tidak memiliki booking aktif.</small>
                            </p>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <a href="rooms.php" class="btn btn-secondary">Batal</a>
                        <button type="submit" class="btn btn-danger">
                            <i class="fas fa-trash me-2"></i>Hapus Kamar
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    <div class="modal-backdrop fade show"></div>
    <?php endif; ?>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Auto-hide alerts after 5 seconds
        setTimeout(function() {
            const alerts = document.querySelectorAll('.alert');
            alerts.forEach(function(alert) {
                const bsAlert = new bootstrap.Alert(alert);
                bsAlert.close();
            });
        }, 5000);

        // Enhanced form validation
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

        // Close modal on escape key
        document.addEventListener('keydown', function(event) {
            if (event.key === 'Escape') {
                const modals = document.querySelectorAll('.modal.show');
                modals.forEach(function(modal) {
                    window.location.href = 'rooms.php';
                });
            }
        });
    </script>
</body>
</html>
