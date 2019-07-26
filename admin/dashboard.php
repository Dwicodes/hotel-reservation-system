<?php
/**
 * ============================================================================
 * HOTEL RESERVATION SYSTEM - ADMIN DASHBOARD
 * ============================================================================
 * Version: 1.0
 * Date: 2019-07-26
 * Description: Main admin dashboard with hotel statistics and overview
 * ============================================================================
 */

// Include configuration
require_once '../config.php';

// Check if user is logged in and has admin role
require_auth('admin');

// Get current date info
$current_date = date('Y-m-d');
$current_month = date('Y-m');
$current_year = date('Y');

/**
 * Get dashboard statistics
 */
function getDashboardStats() {
    global $conn, $current_date, $current_month;
    
    $stats = [];
    
    // Total Rooms
    $result = $conn->query("SELECT COUNT(*) as total FROM rooms");
    $stats['total_rooms'] = $result->fetch_assoc()['total'];
    
    // Available Rooms
    $result = $conn->query("SELECT COUNT(*) as total FROM rooms WHERE status = 'available'");
    $stats['available_rooms'] = $result->fetch_assoc()['total'];
    
    // Occupied Rooms
    $result = $conn->query("SELECT COUNT(*) as total FROM rooms WHERE status = 'occupied'");
    $stats['occupied_rooms'] = $result->fetch_assoc()['total'];
    
    // Maintenance Rooms
    $result = $conn->query("SELECT COUNT(*) as total FROM rooms WHERE status IN ('maintenance', 'out-of-order')");
    $stats['maintenance_rooms'] = $result->fetch_assoc()['total'];
    
    // Total Bookings
    $result = $conn->query("SELECT COUNT(*) as total FROM bookings");
    $stats['total_bookings'] = $result->fetch_assoc()['total'];
    
    // Active Bookings (pending, confirmed, checked-in)
    $result = $conn->query("SELECT COUNT(*) as total FROM bookings WHERE booking_status IN ('pending', 'confirmed', 'checked-in')");
    $stats['active_bookings'] = $result->fetch_assoc()['total'];
    
    // Today's Check-ins
    $result = $conn->query("SELECT COUNT(*) as total FROM bookings WHERE check_in_date = '$current_date' AND booking_status IN ('confirmed', 'checked-in')");
    $stats['today_checkins'] = $result->fetch_assoc()['total'];
    
    // Today's Check-outs
    $result = $conn->query("SELECT COUNT(*) as total FROM bookings WHERE check_out_date = '$current_date' AND booking_status = 'checked-in'");
    $stats['today_checkouts'] = $result->fetch_assoc()['total'];
    
    // Total Registered Users
    $result = $conn->query("SELECT COUNT(*) as total FROM users WHERE role = 'guest'");
    $stats['total_guests'] = $result->fetch_assoc()['total'];
    
    // Total Staff
    $result = $conn->query("SELECT COUNT(*) as total FROM users WHERE role IN ('admin', 'receptionist')");
    $stats['total_staff'] = $result->fetch_assoc()['total'];
    
    // This Month's Revenue
    $result = $conn->query("
        SELECT COALESCE(SUM(total_amount), 0) as revenue 
        FROM bookings 
        WHERE DATE_FORMAT(created_at, '%Y-%m') = '$current_month' 
        AND booking_status NOT IN ('cancelled')
    ");
    $stats['monthly_revenue'] = $result->fetch_assoc()['revenue'];
    
    // Occupancy Rate (%)
    if ($stats['total_rooms'] > 0) {
        $stats['occupancy_rate'] = round(($stats['occupied_rooms'] / $stats['total_rooms']) * 100, 1);
    } else {
        $stats['occupancy_rate'] = 0;
    }
    
    return $stats;
}

/**
 * Get recent bookings
 */
function getRecentBookings($limit = 5) {
    global $conn;
    
    $query = "
        SELECT b.booking_id, b.booking_reference, b.check_in_date, b.check_out_date, 
               b.booking_status, b.total_amount, b.created_at,
               u.first_name, u.last_name, u.email,
               r.room_number, rt.type_name
        FROM bookings b
        LEFT JOIN users u ON b.user_id = u.user_id
        LEFT JOIN rooms r ON b.room_id = r.room_id
        LEFT JOIN room_types rt ON r.type_id = rt.type_id
        ORDER BY b.created_at DESC
        LIMIT ?
    ";
    
    $stmt = $conn->prepare($query);
    $stmt->bind_param("i", $limit);
    $stmt->execute();
    $result = $stmt->get_result();
    $bookings = $result->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    
    return $bookings;
}

/**
 * Get recent activities
 */
function getRecentActivities($limit = 10) {
    global $conn;
    
    $query = "
        SELECT al.*, u.first_name, u.last_name 
        FROM activity_logs al
        LEFT JOIN users u ON al.user_id = u.user_id
        ORDER BY al.created_at DESC
        LIMIT ?
    ";
    
    $stmt = $conn->prepare($query);
    $stmt->bind_param("i", $limit);
    $stmt->execute();
    $result = $stmt->get_result();
    $activities = $result->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    
    return $activities;
}

/**
 * Get monthly booking chart data
 */
function getMonthlyBookingData() {
    global $conn, $current_year;
    
    $data = [];
    for ($i = 1; $i <= 12; $i++) {
        $month = sprintf('%02d', $i);
        $result = $conn->query("
            SELECT COUNT(*) as total 
            FROM bookings 
            WHERE DATE_FORMAT(created_at, '%Y-%m') = '$current_year-$month'
        ");
        $data[] = $result->fetch_assoc()['total'];
    }
    
    return $data;
}

// Get dashboard data
$stats = getDashboardStats();
$recent_bookings = getRecentBookings();
$recent_activities = getRecentActivities();
$monthly_booking_data = getMonthlyBookingData();
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Dashboard - <?php echo APP_NAME; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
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
        
        .top-bar {
            background: white;
            padding: 15px 30px;
            border-radius: 15px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
            margin-bottom: 30px;
        }
        
        .stats-card {
            background: white;
            border-radius: 15px;
            padding: 25px;
            box-shadow: 0 2px 15px rgba(0,0,0,0.1);
            border: none;
            transition: all 0.3s ease;
            height: 100%;
        }
        
        .stats-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 5px 25px rgba(0,0,0,0.15);
        }
        
        .stats-icon {
            width: 60px;
            height: 60px;
            border-radius: 15px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 24px;
            color: white;
            margin-bottom: 15px;
        }
        
        .stats-number {
            font-size: 2.5rem;
            font-weight: 700;
            margin-bottom: 5px;
        }
        
        .stats-label {
            color: #6c757d;
            font-size: 0.9rem;
            font-weight: 500;
        }
        
        .chart-container {
            background: white;
            border-radius: 15px;
            padding: 25px;
            box-shadow: 0 2px 15px rgba(0,0,0,0.1);
            margin-bottom: 20px;
        }
        
        .table-container {
            background: white;
            border-radius: 15px;
            box-shadow: 0 2px 15px rgba(0,0,0,0.1);
            overflow: hidden;
        }
        
        .table-header {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            padding: 20px 25px;
            font-weight: 600;
        }
        
        .table tbody tr:hover {
            background-color: #f8f9fa;
        }
        
        .badge-status {
            padding: 5px 12px;
            border-radius: 20px;
            font-size: 11px;
            font-weight: 600;
            text-transform: uppercase;
        }
        
        .badge-pending {
            background-color: #fff3cd;
            color: #856404;
        }
        
        .badge-confirmed {
            background-color: #d1ecf1;
            color: #0c5460;
        }
        
        .badge-checked-in {
            background-color: #d4edda;
            color: #155724;
        }
        
        .badge-checked-out {
            background-color: #f8d7da;
            color: #721c24;
        }
        
        .badge-cancelled {
            background-color: #f5c6cb;
            color: #721c24;
        }
        
        .activity-item {
            padding: 15px;
            border-bottom: 1px solid #e9ecef;
        }
        
        .activity-item:last-child {
            border-bottom: none;
        }
        
        .activity-icon {
            width: 35px;
            height: 35px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 14px;
            color: white;
            margin-right: 15px;
        }
        
        .welcome-card {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            border-radius: 15px;
            padding: 30px;
            margin-bottom: 30px;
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
            
            .stats-card {
                margin-bottom: 20px;
            }
        }
        
        .progress-circle {
            position: relative;
            width: 80px;
            height: 80px;
        }
        
        .progress-circle svg {
            transform: rotate(-90deg);
        }
        
        .progress-circle .progress-text {
            position: absolute;
            top: 50%;
            left: 50%;
            transform: translate(-50%, -50%);
            font-size: 14px;
            font-weight: 600;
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
                <a href="dashboard.php" class="nav-link active">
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
                <a href="users.php" class="nav-link">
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
        <!-- Top Bar -->
        <div class="top-bar d-flex justify-content-between align-items-center">
            <div>
                <h5 class="mb-0">Selamat datang, <?php echo htmlspecialchars($_SESSION['full_name']); ?>!</h5>
                <small class="text-muted">
                    <i class="fas fa-calendar me-1"></i>
                    <?php echo date('l, d F Y'); ?>
                </small>
            </div>
            <div>
                <span class="badge bg-primary">
                    <i class="fas fa-clock me-1"></i>
                    <?php echo date('H:i'); ?>
                </span>
            </div>
        </div>

        <!-- Welcome Card -->
        <div class="welcome-card">
            <div class="row align-items-center">
                <div class="col-md-8">
                    <h2 class="mb-3">Dashboard Admin Hotel</h2>
                    <p class="mb-0 opacity-75">
                        Kelola sistem reservasi hotel dengan mudah. Monitor statistik real-time, 
                        manajemen kamar, booking, dan laporan lengkap.
                    </p>
                </div>
                <div class="col-md-4 text-center">
                    <i class="fas fa-chart-line fa-5x opacity-50"></i>
                </div>
            </div>
        </div>

        <!-- Statistics Cards -->
        <div class="row mb-4">
            <div class="col-lg-3 col-md-6 mb-3">
                <div class="stats-card">
                    <div class="stats-icon" style="background: linear-gradient(135deg, #667eea, #764ba2);">
                        <i class="fas fa-bed"></i>
                    </div>
                    <div class="stats-number text-primary"><?php echo $stats['total_rooms']; ?></div>
                    <div class="stats-label">Total Kamar</div>
                    <small class="text-success">
                        <i class="fas fa-check-circle me-1"></i>
                        <?php echo $stats['available_rooms']; ?> tersedia
                    </small>
                </div>
            </div>
            
            <div class="col-lg-3 col-md-6 mb-3">
                <div class="stats-card">
                    <div class="stats-icon" style="background: linear-gradient(135deg, #28a745, #20c997);">
                        <i class="fas fa-calendar-check"></i>
                    </div>
                    <div class="stats-number text-success"><?php echo $stats['active_bookings']; ?></div>
                    <div class="stats-label">Booking Aktif</div>
                    <small class="text-info">
                        <i class="fas fa-chart-line me-1"></i>
                        <?php echo $stats['total_bookings']; ?> total booking
                    </small>
                </div>
            </div>
            
            <div class="col-lg-3 col-md-6 mb-3">
                <div class="stats-card">
                    <div class="stats-icon" style="background: linear-gradient(135deg, #ffc107, #fd7e14);">
                        <i class="fas fa-users"></i>
                    </div>
                    <div class="stats-number text-warning"><?php echo $stats['total_guests']; ?></div>
                    <div class="stats-label">Tamu Terdaftar</div>
                    <small class="text-secondary">
                        <i class="fas fa-user-tie me-1"></i>
                        <?php echo $stats['total_staff']; ?> staff
                    </small>
                </div>
            </div>
            
            <div class="col-lg-3 col-md-6 mb-3">
                <div class="stats-card">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <div class="stats-icon" style="background: linear-gradient(135deg, #dc3545, #e83e8c);">
                                <i class="fas fa-percentage"></i>
                            </div>
                            <div class="stats-number text-danger"><?php echo $stats['occupancy_rate']; ?>%</div>
                            <div class="stats-label">Tingkat Hunian</div>
                        </div>
                        <div class="progress-circle">
                            <svg width="80" height="80">
                                <circle cx="40" cy="40" r="35" fill="none" stroke="#e9ecef" stroke-width="6"/>
                                <circle cx="40" cy="40" r="35" fill="none" stroke="#dc3545" stroke-width="6"
                                        stroke-dasharray="<?php echo 2 * 3.14159 * 35; ?>"
                                        stroke-dashoffset="<?php echo 2 * 3.14159 * 35 * (1 - $stats['occupancy_rate'] / 100); ?>"/>
                            </svg>
                            <div class="progress-text"><?php echo $stats['occupancy_rate']; ?>%</div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Quick Stats Row -->
        <div class="row mb-4">
            <div class="col-lg-6">
                <div class="row">
                    <div class="col-6 mb-3">
                        <div class="stats-card text-center">
                            <div class="stats-icon mx-auto" style="background: linear-gradient(135deg, #17a2b8, #007bff);">
                                <i class="fas fa-sign-in-alt"></i>
                            </div>
                            <div class="stats-number text-info"><?php echo $stats['today_checkins']; ?></div>
                            <div class="stats-label">Check-in Hari Ini</div>
                        </div>
                    </div>
                    <div class="col-6 mb-3">
                        <div class="stats-card text-center">
                            <div class="stats-icon mx-auto" style="background: linear-gradient(135deg, #6f42c1, #e83e8c);">
                                <i class="fas fa-sign-out-alt"></i>
                            </div>
                            <div class="stats-number text-purple"><?php echo $stats['today_checkouts']; ?></div>
                            <div class="stats-label">Check-out Hari Ini</div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-lg-6">
                <div class="stats-card">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <div class="stats-icon" style="background: linear-gradient(135deg, #28a745, #20c997);">
                                <i class="fas fa-money-bill-wave"></i>
                            </div>
                            <div class="stats-number text-success"><?php echo format_currency($stats['monthly_revenue']); ?></div>
                            <div class="stats-label">Pendapatan Bulan Ini</div>
                            <small class="text-muted">
                                <i class="fas fa-calendar me-1"></i>
                                <?php echo date('F Y'); ?>
                            </small>
                        </div>
                        <div class="text-end">
                            <i class="fas fa-chart-line fa-3x text-success opacity-25"></i>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Charts and Tables Row -->
        <div class="row">
            <div class="col-lg-8">
                <!-- Booking Chart -->
                <div class="chart-container">
                    <h5 class="mb-3">
                        <i class="fas fa-chart-bar me-2 text-primary"></i>
                        Statistik Booking Bulanan <?php echo $current_year; ?>
                    </h5>
                    <canvas id="bookingChart" height="100"></canvas>
                </div>
                
                <!-- Recent Bookings -->
                <div class="table-container">
                    <div class="table-header">
                        <i class="fas fa-list me-2"></i>
                        Booking Terbaru
                    </div>
                    <div class="table-responsive">
                        <table class="table table-hover mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th>Referensi</th>
                                    <th>Tamu</th>
                                    <th>Kamar</th>
                                    <th>Check-in</th>
                                    <th>Status</th>
                                    <th>Total</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($recent_bookings as $booking): ?>
                                    <tr>
                                        <td>
                                            <strong><?php echo htmlspecialchars($booking['booking_reference']); ?></strong>
                                        </td>
                                        <td>
                                            <?php echo htmlspecialchars($booking['first_name'] . ' ' . $booking['last_name']); ?>
                                            <br>
                                            <small class="text-muted"><?php echo htmlspecialchars($booking['email']); ?></small>
                                        </td>
                                        <td>
                                            <?php echo htmlspecialchars($booking['room_number']); ?>
                                            <br>
                                            <small class="text-muted"><?php echo htmlspecialchars($booking['type_name']); ?></small>
                                        </td>
                                        <td><?php echo date('d/m/Y', strtotime($booking['check_in_date'])); ?></td>
                                        <td>
                                            <span class="badge-status badge-<?php echo $booking['booking_status']; ?>">
                                                <?php
                                                $status_labels = [
                                                    'pending' => 'Pending',
                                                    'confirmed' => 'Confirmed',
                                                    'checked-in' => 'Check-in',
                                                    'checked-out' => 'Check-out',
                                                    'cancelled' => 'Cancelled'
                                                ];
                                                echo $status_labels[$booking['booking_status']] ?? $booking['booking_status'];
                                                ?>
                                            </span>
                                        </td>
                                        <td>
                                            <strong><?php echo format_currency($booking['total_amount']); ?></strong>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                                
                                <?php if (empty($recent_bookings)): ?>
                                    <tr>
                                        <td colspan="6" class="text-center py-4 text-muted">
                                            <i class="fas fa-inbox fa-2x mb-2"></i>
                                            <br>Belum ada booking
                                        </td>
                                    </tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
            
            <div class="col-lg-4">
                <!-- Recent Activities -->
                <div class="table-container">
                    <div class="table-header">
                        <i class="fas fa-history me-2"></i>
                        Aktivitas Terbaru
                    </div>
                    <div style="max-height: 500px; overflow-y: auto;">
                        <?php foreach ($recent_activities as $activity): ?>
                            <div class="activity-item d-flex align-items-start">
                                <div class="activity-icon" style="background: 
                                    <?php 
                                    $colors = [
                                        'login' => '#28a745',
                                        'logout' => '#dc3545',
                                        'create' => '#007bff',
                                        'update' => '#ffc107',
                                        'delete' => '#dc3545'
                                    ];
                                    echo $colors[$activity['action']] ?? '#6c757d';
                                    ?>">
                                    <i class="fas fa-<?php 
                                        $icons = [
                                            'login' => 'sign-in-alt',
                                            'logout' => 'sign-out-alt',
                                            'create' => 'plus',
                                            'update' => 'edit',
                                            'delete' => 'trash'
                                        ];
                                        echo $icons[$activity['action']] ?? 'info';
                                    ?>"></i>
                                </div>
                                <div class="flex-grow-1">
                                    <div class="small">
                                        <strong>
                                            <?php echo htmlspecialchars($activity['first_name'] . ' ' . $activity['last_name']); ?>
                                        </strong>
                                        <?php echo htmlspecialchars($activity['description']); ?>
                                    </div>
                                    <small class="text-muted">
                                        <i class="fas fa-clock me-1"></i>
                                        <?php echo date('d/m/Y H:i', strtotime($activity['created_at'])); ?>
                                    </small>
                                </div>
                            </div>
                        <?php endforeach; ?>
                        
                        <?php if (empty($recent_activities)): ?>
                            <div class="text-center py-4 text-muted">
                                <i class="fas fa-history fa-2x mb-2"></i>
                                <br>Belum ada aktivitas
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Booking Chart
        const ctx = document.getElementById('bookingChart').getContext('2d');
        const bookingChart = new Chart(ctx, {
            type: 'line',
            data: {
                labels: ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'],
                datasets: [{
                    label: 'Booking per Bulan',
                    data: <?php echo json_encode($monthly_booking_data); ?>,
                    borderColor: '#667eea',
                    backgroundColor: 'rgba(102, 126, 234, 0.1)',
                    borderWidth: 3,
                    fill: true,
                    tension: 0.4,
                    pointBackgroundColor: '#667eea',
                    pointBorderColor: '#fff',
                    pointBorderWidth: 2,
                    pointRadius: 6
                }]
            },
            options: {
                responsive: true,
                plugins: {
                    legend: {
                        display: true,
                        position: 'top'
                    }
                },
                scales: {
                    y: {
                        beginAtZero: true,
                        grid: {
                            borderDash: [2, 2]
                        }
                    },
                    x: {
                        grid: {
                            display: false
                        }
                    }
                },
                elements: {
                    point: {
                        hoverRadius: 8
                    }
                }
            }
        });

        // Real-time clock update
        function updateClock() {
            const now = new Date();
            const timeString = now.toLocaleTimeString('id-ID', { 
                hour: '2-digit', 
                minute: '2-digit' 
            });
            document.querySelector('.badge.bg-primary').innerHTML = 
                '<i class="fas fa-clock me-1"></i>' + timeString;
        }

        // Update clock every minute
        setInterval(updateClock, 60000);

        // Auto refresh page every 5 minutes to get fresh data
        setTimeout(() => {
            location.reload();
        }, 300000);
    </script>
</body>
</html>
