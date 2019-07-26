<?php
/**
 * ============================================================================
 * HOTEL RESERVATION SYSTEM - ADMIN USERS MANAGEMENT
 * ============================================================================
 * Version: 1.0
 * Date: 2019-07-26
 * Description: CRUD operations for user management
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
$user_id = $_GET['id'] ?? '';

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    
    // Verify CSRF token
    if (!verify_csrf_token($_POST['csrf_token'] ?? '')) {
        $error_message = 'Invalid security token. Please try again.';
    } else {
        switch ($action) {
            case 'add':
                $result = addUser();
                if ($result['success']) {
                    $success_message = $result['message'];
                } else {
                    $error_message = $result['message'];
                }
                break;
                
            case 'edit':
                $result = editUser();
                if ($result['success']) {
                    $success_message = $result['message'];
                } else {
                    $error_message = $result['message'];
                }
                break;
                
            case 'delete':
                $result = deleteUser();
                if ($result['success']) {
                    $success_message = $result['message'];
                } else {
                    $error_message = $result['message'];
                }
                break;
                
            case 'toggle_status':
                $result = toggleUserStatus();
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
if ($_SERVER['REQUEST_METHOD'] === 'GET' && $action === 'delete' && !empty($user_id)) {
    // For security, we'll show a confirmation instead of direct delete
    $action = 'confirm_delete';
}

/**
 * Add new user
 */
function addUser() {
    global $conn;
    
    $first_name = sanitize_input($_POST['first_name']);
    $last_name = sanitize_input($_POST['last_name']);
    $email = sanitize_input($_POST['email']);
    $phone = sanitize_input($_POST['phone'] ?? '');
    $password = $_POST['password'] ?? '';
    $role = sanitize_input($_POST['role']);
    $is_active = isset($_POST['is_active']) ? 1 : 0;
    
    // Validate input
    if (empty($first_name) || empty($last_name) || empty($email) || empty($password) || empty($role)) {
        return ['success' => false, 'message' => 'Semua field wajib harus diisi.'];
    }
    
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        return ['success' => false, 'message' => 'Format email tidak valid.'];
    }
    
    if (strlen($password) < 6) {
        return ['success' => false, 'message' => 'Password minimal 6 karakter.'];
    }
    
    if (!in_array($role, ['admin', 'receptionist', 'guest'])) {
        return ['success' => false, 'message' => 'Role tidak valid.'];
    }
    
    // Check if email already exists
    $check_stmt = $conn->prepare("SELECT user_id FROM users WHERE email = ?");
    $check_stmt->bind_param("s", $email);
    $check_stmt->execute();
    $check_result = $check_stmt->get_result();
    
    if ($check_result->num_rows > 0) {
        $check_stmt->close();
        return ['success' => false, 'message' => 'Email sudah terdaftar.'];
    }
    $check_stmt->close();
    
    // Hash password
    $hashed_password = password_hash($password, PASSWORD_DEFAULT);
    
    // Insert new user
    $stmt = $conn->prepare("
        INSERT INTO users (first_name, last_name, email, phone, password, role, is_active, email_verified, created_at) 
        VALUES (?, ?, ?, ?, ?, ?, ?, 1, NOW())
    ");
    $stmt->bind_param("ssssssi", $first_name, $last_name, $email, $phone, $hashed_password, $role, $is_active);
    
    if ($stmt->execute()) {
        $new_user_id = $conn->insert_id;
        $stmt->close();
        
        // Log activity
        log_activity('create', "Created new user: $first_name $last_name ($email) with role: $role", 'users', $new_user_id);
        
        return ['success' => true, 'message' => "User $first_name $last_name berhasil ditambahkan."];
    } else {
        $stmt->close();
        return ['success' => false, 'message' => 'Gagal menambahkan user: ' . $conn->error];
    }
}

/**
 * Edit existing user
 */
function editUser() {
    global $conn;
    
    $user_id = (int)$_POST['user_id'];
    $first_name = sanitize_input($_POST['first_name']);
    $last_name = sanitize_input($_POST['last_name']);
    $email = sanitize_input($_POST['email']);
    $phone = sanitize_input($_POST['phone'] ?? '');
    $password = $_POST['password'] ?? '';
    $role = sanitize_input($_POST['role']);
    $is_active = isset($_POST['is_active']) ? 1 : 0;
    
    // Validate input
    if ($user_id <= 0) {
        return ['success' => false, 'message' => 'ID user tidak valid.'];
    }
    
    if (empty($first_name) || empty($last_name) || empty($email) || empty($role)) {
        return ['success' => false, 'message' => 'Semua field wajib harus diisi.'];
    }
    
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        return ['success' => false, 'message' => 'Format email tidak valid.'];
    }
    
    if (!in_array($role, ['admin', 'receptionist', 'guest'])) {
        return ['success' => false, 'message' => 'Role tidak valid.'];
    }
    
    // Check if email already exists (excluding current user)
    $check_stmt = $conn->prepare("SELECT user_id FROM users WHERE email = ? AND user_id != ?");
    $check_stmt->bind_param("si", $email, $user_id);
    $check_stmt->execute();
    $check_result = $check_stmt->get_result();
    
    if ($check_result->num_rows > 0) {
        $check_stmt->close();
        return ['success' => false, 'message' => 'Email sudah digunakan oleh user lain.'];
    }
    $check_stmt->close();
    
    // Prepare update query
    if (!empty($password)) {
        // Update with new password
        if (strlen($password) < 6) {
            return ['success' => false, 'message' => 'Password minimal 6 karakter.'];
        }
        $hashed_password = password_hash($password, PASSWORD_DEFAULT);
        $stmt = $conn->prepare("
            UPDATE users 
            SET first_name = ?, last_name = ?, email = ?, phone = ?, password = ?, role = ?, is_active = ?, updated_at = NOW()
            WHERE user_id = ?
        ");
        $stmt->bind_param("ssssssii", $first_name, $last_name, $email, $phone, $hashed_password, $role, $is_active, $user_id);
    } else {
        // Update without changing password
        $stmt = $conn->prepare("
            UPDATE users 
            SET first_name = ?, last_name = ?, email = ?, phone = ?, role = ?, is_active = ?, updated_at = NOW()
            WHERE user_id = ?
        ");
        $stmt->bind_param("sssssii", $first_name, $last_name, $email, $phone, $role, $is_active, $user_id);
    }
    
    if ($stmt->execute()) {
        $stmt->close();
        
        // Log activity
        log_activity('update', "Updated user: $first_name $last_name ($email)", 'users', $user_id);
        
        return ['success' => true, 'message' => "User $first_name $last_name berhasil diperbarui."];
    } else {
        $stmt->close();
        return ['success' => false, 'message' => 'Gagal memperbarui user: ' . $conn->error];
    }
}

/**
 * Delete user
 */
function deleteUser() {
    global $conn;
    
    $user_id = (int)$_POST['user_id'];
    
    if ($user_id <= 0) {
        return ['success' => false, 'message' => 'ID user tidak valid.'];
    }
    
    // Don't allow deleting current user
    if ($user_id == $_SESSION['user_id']) {
        return ['success' => false, 'message' => 'Tidak dapat menghapus akun sendiri.'];
    }
    
    // Check if user has active bookings
    $check_stmt = $conn->prepare("
        SELECT COUNT(*) as booking_count 
        FROM bookings 
        WHERE user_id = ? AND booking_status IN ('pending', 'confirmed', 'checked-in')
    ");
    $check_stmt->bind_param("i", $user_id);
    $check_stmt->execute();
    $check_result = $check_stmt->get_result();
    $booking_data = $check_result->fetch_assoc();
    $check_stmt->close();
    
    if ($booking_data['booking_count'] > 0) {
        return ['success' => false, 'message' => 'Tidak dapat menghapus user yang memiliki booking aktif.'];
    }
    
    // Get user info for logging
    $info_stmt = $conn->prepare("SELECT first_name, last_name, email FROM users WHERE user_id = ?");
    $info_stmt->bind_param("i", $user_id);
    $info_stmt->execute();
    $info_result = $info_stmt->get_result();
    $user_info = $info_result->fetch_assoc();
    $info_stmt->close();
    
    if (!$user_info) {
        return ['success' => false, 'message' => 'User tidak ditemukan.'];
    }
    
    // Delete user
    $stmt = $conn->prepare("DELETE FROM users WHERE user_id = ?");
    $stmt->bind_param("i", $user_id);
    
    if ($stmt->execute()) {
        $stmt->close();
        
        // Log activity
        log_activity('delete', "Deleted user: {$user_info['first_name']} {$user_info['last_name']} ({$user_info['email']})", 'users', $user_id);
        
        return ['success' => true, 'message' => "User {$user_info['first_name']} {$user_info['last_name']} berhasil dihapus."];
    } else {
        $stmt->close();
        return ['success' => false, 'message' => 'Gagal menghapus user: ' . $conn->error];
    }
}

/**
 * Toggle user active status
 */
function toggleUserStatus() {
    global $conn;
    
    $user_id = (int)$_POST['user_id'];
    
    if ($user_id <= 0) {
        return ['success' => false, 'message' => 'ID user tidak valid.'];
    }
    
    // Don't allow deactivating current user
    if ($user_id == $_SESSION['user_id']) {
        return ['success' => false, 'message' => 'Tidak dapat menonaktifkan akun sendiri.'];
    }
    
    // Get current status
    $stmt = $conn->prepare("SELECT is_active, first_name, last_name FROM users WHERE user_id = ?");
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $user_data = $result->fetch_assoc();
    $stmt->close();
    
    if (!$user_data) {
        return ['success' => false, 'message' => 'User tidak ditemukan.'];
    }
    
    $new_status = $user_data['is_active'] ? 0 : 1;
    $status_text = $new_status ? 'diaktifkan' : 'dinonaktifkan';
    
    // Update status
    $update_stmt = $conn->prepare("UPDATE users SET is_active = ?, updated_at = NOW() WHERE user_id = ?");
    $update_stmt->bind_param("ii", $new_status, $user_id);
    
    if ($update_stmt->execute()) {
        $update_stmt->close();
        
        // Log activity
        $action_desc = $new_status ? 'activated' : 'deactivated';
        log_activity('update', "User $action_desc: {$user_data['first_name']} {$user_data['last_name']}", 'users', $user_id);
        
        return ['success' => true, 'message' => "User {$user_data['first_name']} {$user_data['last_name']} berhasil $status_text."];
    } else {
        $update_stmt->close();
        return ['success' => false, 'message' => 'Gagal mengubah status user: ' . $conn->error];
    }
}

/**
 * Get user data for editing
 */
function getUserData($user_id) {
    global $conn;
    
    $stmt = $conn->prepare("SELECT * FROM users WHERE user_id = ?");
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $data = $result->fetch_assoc();
    $stmt->close();
    
    return $data;
}

/**
 * Get all users with pagination and search
 */
function getUsers($page = 1, $per_page = 10, $search = '', $role_filter = '') {
    global $conn;
    
    $offset = ($page - 1) * $per_page;
    $search_condition = '';
    $params = [];
    $types = '';
    
    $conditions = [];
    
    if (!empty($search)) {
        $conditions[] = "(first_name LIKE ? OR last_name LIKE ? OR email LIKE ?)";
        $search_param = "%$search%";
        $params = array_merge($params, [$search_param, $search_param, $search_param]);
        $types .= 'sss';
    }
    
    if (!empty($role_filter)) {
        $conditions[] = "role = ?";
        $params[] = $role_filter;
        $types .= 's';
    }
    
    if (!empty($conditions)) {
        $search_condition = "WHERE " . implode(" AND ", $conditions);
    }
    
    // Get total count
    $count_query = "SELECT COUNT(*) as total FROM users $search_condition";
    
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
    
    // Get users data
    $query = "
        SELECT user_id, first_name, last_name, email, phone, role, is_active, email_verified,
               last_login, created_at,
               (SELECT COUNT(*) FROM bookings b WHERE b.user_id = users.user_id) as total_bookings
        FROM users 
        $search_condition
        ORDER BY created_at DESC 
        LIMIT ?, ?
    ";
    
    $limit_params = array_merge($params, [$offset, $per_page]);
    $limit_types = $types . 'ii';
    
    $stmt = $conn->prepare($query);
    $stmt->bind_param($limit_types, ...$limit_params);
    $stmt->execute();
    $result = $stmt->get_result();
    $users = $result->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    
    return [
        'users' => $users,
        'total' => $total,
        'pages' => ceil($total / $per_page),
        'current_page' => $page
    ];
}

// Get data for the page
$search = $_GET['search'] ?? '';
$role_filter = $_GET['role'] ?? '';
$page = max(1, (int)($_GET['page'] ?? 1));
$per_page = 10;

$users_data = getUsers($page, $per_page, $search, $role_filter);

// Get user data for editing
$edit_user = null;
if ($action === 'edit' && !empty($user_id)) {
    $edit_user = getUserData($user_id);
    if (!$edit_user) {
        $error_message = 'User tidak ditemukan.';
        $action = '';
    }
}

// Get user data for deletion confirmation
$delete_user = null;
if ($action === 'confirm_delete' && !empty($user_id)) {
    $delete_user = getUserData($user_id);
    if (!$delete_user) {
        $error_message = 'User tidak ditemukan.';
        $action = '';
    }
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manajemen Pengguna - <?php echo APP_NAME; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <style>
        body {
            background-color: #f8f9fa;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }
        
        .sidebar {
            min-height: 100vh;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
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
        
        .status-active {
            background-color: #d4edda;
            color: #155724;
        }
        
        .status-inactive {
            background-color: #f8d7da;
            color: #721c24;
        }
        
        .role-badge {
            padding: 4px 10px;
            border-radius: 15px;
            font-size: 11px;
            font-weight: 600;
            text-transform: uppercase;
        }
        
        .role-admin {
            background-color: #dc3545;
            color: white;
        }
        
        .role-receptionist {
            background-color: #007bff;
            color: white;
        }
        
        .role-guest {
            background-color: #28a745;
            color: white;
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
                    Admin Panel
                </h4>
            </div>
            
            <nav class="nav flex-column py-3">
                <a href="dashboard.php" class="nav-link">
                    <i class="fas fa-tachometer-alt"></i>
                    Dashboard
                </a>
                <a href="rooms.php" class="nav-link">
                    <i class="fas fa-bed"></i>
                    Manajemen Kamar
                </a>
                <a href="bookings.php" class="nav-link">
                    <i class="fas fa-calendar-check"></i>
                    Booking
                </a>
                <a href="users.php" class="nav-link active">
                    <i class="fas fa-users"></i>
                    Pengguna
                </a>
                <a href="#" class="nav-link">
                    <i class="fas fa-chart-bar"></i>
                    Laporan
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
                <li class="breadcrumb-item"><a href="dashboard.php"><i class="fas fa-home"></i> Dashboard</a></li>
                <li class="breadcrumb-item active">Manajemen Pengguna</li>
            </ol>
        </nav>

        <!-- Page Header -->
        <div class="page-header">
            <div class="d-flex justify-content-between align-items-center">
                <div>
                    <h1><i class="fas fa-users me-3"></i>Manajemen Pengguna</h1>
                    <p>Kelola data pengguna sistem reservasi hotel</p>
                </div>
                <div>
                    <button type="button" class="btn btn-light btn-lg" data-bs-toggle="modal" data-bs-target="#addUserModal">
                        <i class="fas fa-user-plus me-2"></i>Tambah Pengguna
                    </button>
                </div>
            </div>
        </div>

        <!-- Alerts -->
        <?php if (!empty($error_message)): ?>
            <div class="alert alert-danger alert-dismissible fade show" role="alert">
                <i class="fas fa-exclamation-triangle me-2"></i>
                <?php echo $error_message; ?>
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
                    <div class="col-md-4">
                        <label for="search" class="form-label">Cari Pengguna</label>
                        <input type="text" class="form-control" id="search" name="search" 
                               value="<?php echo htmlspecialchars($search); ?>" 
                               placeholder="Cari nama atau email...">
                    </div>
                    <div class="col-md-3">
                        <label for="role" class="form-label">Filter Role</label>
                        <select class="form-select" id="role" name="role">
                            <option value="">Semua Role</option>
                            <option value="admin" <?php echo $role_filter === 'admin' ? 'selected' : ''; ?>>Admin</option>
                            <option value="receptionist" <?php echo $role_filter === 'receptionist' ? 'selected' : ''; ?>>Receptionist</option>
                            <option value="guest" <?php echo $role_filter === 'guest' ? 'selected' : ''; ?>>Guest</option>
                        </select>
                    </div>
                    <div class="col-md-5 d-flex align-items-end">
                        <button type="submit" class="btn btn-primary me-2">
                            <i class="fas fa-search me-2"></i>Cari
                        </button>
                        <a href="users.php" class="btn btn-outline-secondary">
                            <i class="fas fa-refresh me-2"></i>Reset
                        </a>
                    </div>
                </div>
            </form>
        </div>

        <!-- Users Table -->
        <div class="card">
            <div class="card-header">
                <h5 class="mb-0">
                    <i class="fas fa-list me-2"></i>Daftar Pengguna 
                    <span class="badge bg-light text-dark ms-2"><?php echo $users_data['total']; ?> pengguna</span>
                </h5>
            </div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-hover mb-0">
                        <thead>
                            <tr>
                                <th>No</th>
                                <th>Nama Lengkap</th>
                                <th>Email</th>
                                <th>Telepon</th>
                                <th>Role</th>
                                <th>Status</th>
                                <th>Total Booking</th>
                                <th>Last Login</th>
                                <th>Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($users_data['users'])): ?>
                                <tr>
                                    <td colspan="9" class="text-center py-4">
                                        <i class="fas fa-users fa-3x text-muted mb-3"></i>
                                        <p class="text-muted">Tidak ada data pengguna ditemukan.</p>
                                        <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#addUserModal">
                                            <i class="fas fa-user-plus me-2"></i>Tambah Pengguna Pertama
                                        </button>
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($users_data['users'] as $index => $user): ?>
                                    <tr>
                                        <td><?php echo ($page - 1) * $per_page + $index + 1; ?></td>
                                        <td>
                                            <div>
                                                <strong><?php echo htmlspecialchars($user['first_name'] . ' ' . $user['last_name']); ?></strong>
                                                <?php if ($user['user_id'] == $_SESSION['user_id']): ?>
                                                    <span class="badge bg-info ms-1">Anda</span>
                                                <?php endif; ?>
                                            </div>
                                        </td>
                                        <td>
                                            <?php echo htmlspecialchars($user['email']); ?>
                                            <?php if ($user['email_verified']): ?>
                                                <i class="fas fa-check-circle text-success ms-1" title="Email Terverifikasi"></i>
                                            <?php else: ?>
                                                <i class="fas fa-exclamation-circle text-warning ms-1" title="Email Belum Terverifikasi"></i>
                                            <?php endif; ?>
                                        </td>
                                        <td><?php echo htmlspecialchars($user['phone'] ?: '-'); ?></td>
                                        <td>
                                            <span class="role-badge role-<?php echo $user['role']; ?>">
                                                <?php echo ucfirst($user['role']); ?>
                                            </span>
                                        </td>
                                        <td>
                                            <span class="status-badge status-<?php echo $user['is_active'] ? 'active' : 'inactive'; ?>">
                                                <?php echo $user['is_active'] ? 'Aktif' : 'Nonaktif'; ?>
                                            </span>
                                        </td>
                                        <td>
                                            <span class="badge bg-secondary"><?php echo $user['total_bookings']; ?></span>
                                        </td>
                                        <td>
                                            <?php if ($user['last_login']): ?>
                                                <?php echo date('d/m/Y H:i', strtotime($user['last_login'])); ?>
                                            <?php else: ?>
                                                <span class="text-muted">Belum pernah</span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <div class="btn-group btn-group-sm" role="group">
                                                <a href="?action=edit&id=<?php echo $user['user_id']; ?>" 
                                                   class="btn btn-warning" title="Edit">
                                                    <i class="fas fa-edit"></i>
                                                </a>
                                                
                                                <?php if ($user['user_id'] != $_SESSION['user_id']): ?>
                                                    <form method="POST" style="display: inline;" 
                                                          onsubmit="return confirm('Apakah Anda yakin ingin <?php echo $user['is_active'] ? 'menonaktifkan' : 'mengaktifkan'; ?> user ini?')">
                                                        <input type="hidden" name="action" value="toggle_status">
                                                        <input type="hidden" name="user_id" value="<?php echo $user['user_id']; ?>">
                                                        <input type="hidden" name="csrf_token" value="<?php echo generate_csrf_token(); ?>">
                                                        <button type="submit" class="btn btn-<?php echo $user['is_active'] ? 'secondary' : 'success'; ?>" 
                                                                title="<?php echo $user['is_active'] ? 'Nonaktifkan' : 'Aktifkan'; ?>">
                                                            <i class="fas fa-<?php echo $user['is_active'] ? 'ban' : 'check'; ?>"></i>
                                                        </button>
                                                    </form>
                                                    
                                                    <a href="?action=delete&id=<?php echo $user['user_id']; ?>" 
                                                       class="btn btn-danger" title="Hapus">
                                                        <i class="fas fa-trash"></i>
                                                    </a>
                                                <?php endif; ?>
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
        <?php if ($users_data['pages'] > 1): ?>
            <nav aria-label="Users pagination">
                <ul class="pagination">
                    <?php if ($page > 1): ?>
                        <li class="page-item">
                            <a class="page-link" href="?page=<?php echo $page - 1; ?>&search=<?php echo urlencode($search); ?>&role=<?php echo urlencode($role_filter); ?>">
                                <i class="fas fa-chevron-left"></i>
                            </a>
                        </li>
                    <?php endif; ?>
                    
                    <?php for ($i = max(1, $page - 2); $i <= min($users_data['pages'], $page + 2); $i++): ?>
                        <li class="page-item <?php echo $i == $page ? 'active' : ''; ?>">
                            <a class="page-link" href="?page=<?php echo $i; ?>&search=<?php echo urlencode($search); ?>&role=<?php echo urlencode($role_filter); ?>">
                                <?php echo $i; ?>
                            </a>
                        </li>
                    <?php endfor; ?>
                    
                    <?php if ($page < $users_data['pages']): ?>
                        <li class="page-item">
                            <a class="page-link" href="?page=<?php echo $page + 1; ?>&search=<?php echo urlencode($search); ?>&role=<?php echo urlencode($role_filter); ?>">
                                <i class="fas fa-chevron-right"></i>
                            </a>
                        </li>
                    <?php endif; ?>
                </ul>
            </nav>
        <?php endif; ?>
    </div>

    <!-- Add User Modal -->
    <div class="modal fade" id="addUserModal" tabindex="-1" aria-labelledby="addUserModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="addUserModalLabel">
                        <i class="fas fa-user-plus me-2"></i>Tambah Pengguna Baru
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <form method="POST" action="">
                    <div class="modal-body">
                        <input type="hidden" name="action" value="add">
                        <input type="hidden" name="csrf_token" value="<?php echo generate_csrf_token(); ?>">
                        
                        <div class="row g-3">
                            <div class="col-md-6">
                                <label for="add_first_name" class="form-label">Nama Depan *</label>
                                <input type="text" class="form-control" id="add_first_name" name="first_name" required>
                            </div>
                            
                            <div class="col-md-6">
                                <label for="add_last_name" class="form-label">Nama Belakang *</label>
                                <input type="text" class="form-control" id="add_last_name" name="last_name" required>
                            </div>
                            
                            <div class="col-md-6">
                                <label for="add_email" class="form-label">Email *</label>
                                <input type="email" class="form-control" id="add_email" name="email" required>
                            </div>
                            
                            <div class="col-md-6">
                                <label for="add_phone" class="form-label">Nomor Telepon</label>
                                <input type="tel" class="form-control" id="add_phone" name="phone">
                            </div>
                            
                            <div class="col-md-6">
                                <label for="add_password" class="form-label">Password *</label>
                                <input type="password" class="form-control" id="add_password" name="password" required minlength="6">
                                <small class="form-text text-muted">Minimal 6 karakter</small>
                            </div>
                            
                            <div class="col-md-6">
                                <label for="add_role" class="form-label">Role *</label>
                                <select class="form-select" id="add_role" name="role" required>
                                    <option value="">Pilih Role</option>
                                    <option value="admin">Admin</option>
                                    <option value="receptionist">Receptionist</option>
                                    <option value="guest">Guest</option>
                                </select>
                            </div>
                            
                            <div class="col-12">
                                <div class="form-check">
                                    <input class="form-check-input" type="checkbox" id="add_is_active" name="is_active" checked>
                                    <label class="form-check-label" for="add_is_active">
                                        Status Aktif
                                    </label>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
                        <button type="submit" class="btn btn-primary">
                            <i class="fas fa-save me-2"></i>Simpan Pengguna
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Edit User Modal -->
    <?php if ($action === 'edit' && $edit_user): ?>
    <div class="modal fade show" id="editUserModal" tabindex="-1" style="display: block;">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">
                        <i class="fas fa-user-edit me-2"></i>Edit Pengguna: <?php echo htmlspecialchars($edit_user['first_name'] . ' ' . $edit_user['last_name']); ?>
                    </h5>
                    <a href="users.php" class="btn-close"></a>
                </div>
                <form method="POST" action="">
                    <div class="modal-body">
                        <input type="hidden" name="action" value="edit">
                        <input type="hidden" name="user_id" value="<?php echo $edit_user['user_id']; ?>">
                        <input type="hidden" name="csrf_token" value="<?php echo generate_csrf_token(); ?>">
                        
                        <div class="row g-3">
                            <div class="col-md-6">
                                <label for="edit_first_name" class="form-label">Nama Depan *</label>
                                <input type="text" class="form-control" id="edit_first_name" name="first_name" 
                                       value="<?php echo htmlspecialchars($edit_user['first_name']); ?>" required>
                            </div>
                            
                            <div class="col-md-6">
                                <label for="edit_last_name" class="form-label">Nama Belakang *</label>
                                <input type="text" class="form-control" id="edit_last_name" name="last_name" 
                                       value="<?php echo htmlspecialchars($edit_user['last_name']); ?>" required>
                            </div>
                            
                            <div class="col-md-6">
                                <label for="edit_email" class="form-label">Email *</label>
                                <input type="email" class="form-control" id="edit_email" name="email" 
                                       value="<?php echo htmlspecialchars($edit_user['email']); ?>" required>
                            </div>
                            
                            <div class="col-md-6">
                                <label for="edit_phone" class="form-label">Nomor Telepon</label>
                                <input type="tel" class="form-control" id="edit_phone" name="phone" 
                                       value="<?php echo htmlspecialchars($edit_user['phone']); ?>">
                            </div>
                            
                            <div class="col-md-6">
                                <label for="edit_password" class="form-label">Password Baru</label>
                                <input type="password" class="form-control" id="edit_password" name="password" minlength="6">
                                <small class="form-text text-muted">Kosongkan jika tidak ingin mengubah password</small>
                            </div>
                            
                            <div class="col-md-6">
                                <label for="edit_role" class="form-label">Role *</label>
                                <select class="form-select" id="edit_role" name="role" required>
                                    <option value="admin" <?php echo $edit_user['role'] === 'admin' ? 'selected' : ''; ?>>Admin</option>
                                    <option value="receptionist" <?php echo $edit_user['role'] === 'receptionist' ? 'selected' : ''; ?>>Receptionist</option>
                                    <option value="guest" <?php echo $edit_user['role'] === 'guest' ? 'selected' : ''; ?>>Guest</option>
                                </select>
                            </div>
                            
                            <div class="col-12">
                                <div class="form-check">
                                    <input class="form-check-input" type="checkbox" id="edit_is_active" name="is_active" 
                                           <?php echo $edit_user['is_active'] ? 'checked' : ''; ?>>
                                    <label class="form-check-label" for="edit_is_active">
                                        Status Aktif
                                    </label>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <a href="users.php" class="btn btn-secondary">Batal</a>
                        <button type="submit" class="btn btn-primary">
                            <i class="fas fa-save me-2"></i>Update Pengguna
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    <div class="modal-backdrop fade show"></div>
    <?php endif; ?>

    <!-- Delete Confirmation Modal -->
    <?php if ($action === 'confirm_delete' && $delete_user): ?>
    <div class="modal fade show" id="deleteUserModal" tabindex="-1" style="display: block;">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header bg-danger text-white">
                    <h5 class="modal-title">
                        <i class="fas fa-trash me-2"></i>Konfirmasi Hapus Pengguna
                    </h5>
                    <a href="users.php" class="btn-close btn-close-white"></a>
                </div>
                <form method="POST" action="">
                    <div class="modal-body">
                        <input type="hidden" name="action" value="delete">
                        <input type="hidden" name="user_id" value="<?php echo $delete_user['user_id']; ?>">
                        <input type="hidden" name="csrf_token" value="<?php echo generate_csrf_token(); ?>">
                        
                        <div class="text-center">
                            <i class="fas fa-exclamation-triangle fa-3x text-warning mb-3"></i>
                            <h5>Apakah Anda yakin ingin menghapus pengguna ini?</h5>
                            <div class="alert alert-info">
                                <strong>Nama:</strong> <?php echo htmlspecialchars($delete_user['first_name'] . ' ' . $delete_user['last_name']); ?><br>
                                <strong>Email:</strong> <?php echo htmlspecialchars($delete_user['email']); ?><br>
                                <strong>Role:</strong> <?php echo ucfirst($delete_user['role']); ?>
                            </div>
                            <p class="text-muted">
                                <small>Aksi ini tidak dapat dibatalkan. Pastikan pengguna tidak memiliki booking aktif.</small>
                            </p>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <a href="users.php" class="btn btn-secondary">Batal</a>
                        <button type="submit" class="btn btn-danger">
                            <i class="fas fa-trash me-2"></i>Hapus Pengguna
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
                    window.location.href = 'users.php';
                });
            }
        });

        // Phone number formatting
        document.querySelectorAll('input[type="tel"]').forEach(function(input) {
            input.addEventListener('input', function() {
                let value = this.value.replace(/\D/g, '');
                
                if (value.startsWith('62')) {
                    value = '+' + value;
                } else if (value.startsWith('0')) {
                    value = '+62' + value.substring(1);
                } else if (value.length > 0 && !value.startsWith('+')) {
                    value = '+62' + value;
                }
                
                this.value = value;
            });
        });

        // Confirm action for status toggle
        document.querySelectorAll('form[onsubmit]').forEach(function(form) {
            form.addEventListener('submit', function(e) {
                if (!confirm(this.getAttribute('onsubmit').replace('return confirm(\'', '').replace('\')', ''))) {
                    e.preventDefault();
                }
            });
        });
    </script>
</body>
</html>
