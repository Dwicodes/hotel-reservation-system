<?php
/**
 * ============================================================================
 * HOTEL RESERVATION SYSTEM - LOGIN PAGE
 * ============================================================================
 * Version: 1.0
 * Date: 2019-07-26
 * Description: User authentication and login form
 * ============================================================================
 */

// Include configuration
require_once 'config.php';

// Initialize variables
$error_message = '';
$success_message = '';
$email = '';

// Check if already logged in
if (is_logged_in()) {
    $role = $_SESSION['role'];
    switch ($role) {
        case 'admin':
            header('Location: admin/dashboard.php');
            break;
        case 'receptionist':
            header('Location: receptionist/dashboard.php');
            break;
        case 'guest':
            header('Location: guest/dashboard.php');
            break;
        default:
            header('Location: index.php');
    }
    exit();
}

// Handle logout message
if (isset($_GET['logout']) && $_GET['logout'] == '1') {
    $success_message = 'Anda telah berhasil logout dari sistem.';
}

// Handle session timeout message
if (isset($_GET['timeout']) && $_GET['timeout'] == '1') {
    $error_message = 'Sesi Anda telah berakhir. Silakan login kembali.';
}

// Handle registration success message
if (isset($_GET['registered']) && $_GET['registered'] == '1') {
    $success_message = 'Registrasi berhasil! Silakan login dengan akun Anda.';
}

// Process login form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Verify CSRF token
    if (!verify_csrf_token($_POST['csrf_token'] ?? '')) {
        $error_message = 'Invalid security token. Please try again.';
    } else {
        // Get form data
        $email = sanitize_input($_POST['email'] ?? '');
        $password = $_POST['password'] ?? '';
        $remember_me = isset($_POST['remember_me']);
        
        // Validate input
        if (empty($email)) {
            $error_message = 'Email tidak boleh kosong.';
        } elseif (empty($password)) {
            $error_message = 'Password tidak boleh kosong.';
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error_message = 'Format email tidak valid.';
        } else {
            // Check login attempts (simple rate limiting)
            $ip_address = $_SERVER['REMOTE_ADDR'];
            $stmt = $conn->prepare("
                SELECT COUNT(*) as attempts 
                FROM activity_logs 
                WHERE ip_address = ? 
                AND action = 'login' 
                AND description LIKE '%failed%' 
                AND created_at > DATE_SUB(NOW(), INTERVAL 15 MINUTE)
            ");
            $stmt->bind_param("s", $ip_address);
            $stmt->execute();
            $result = $stmt->get_result();
            $attempts = $result->fetch_assoc()['attempts'];
            $stmt->close();
            
            if ($attempts >= MAX_LOGIN_ATTEMPTS) {
                $error_message = 'Terlalu banyak percobaan login gagal. Silakan coba lagi dalam 15 menit.';
                log_activity('login', "Login blocked due to too many failed attempts for email: $email");
            } else {
                // Query user from database
                $stmt = $conn->prepare("
                    SELECT user_id, email, password, first_name, last_name, role, is_active, email_verified 
                    FROM users 
                    WHERE email = ? AND is_active = 1
                ");
                $stmt->bind_param("s", $email);
                $stmt->execute();
                $result = $stmt->get_result();
                
                if ($result->num_rows === 1) {
                    $user = $result->fetch_assoc();
                    
                    // Verify password
                    if (password_verify($password, $user['password'])) {
                        // Check if email is verified (for guests)
                        if ($user['role'] === 'guest' && !$user['email_verified']) {
                            $error_message = 'Akun Anda belum diverifikasi. Silakan periksa email untuk link verifikasi.';
                            log_activity('login', "Login failed - email not verified for: $email");
                        } else {
                            // Login successful
                            $_SESSION['user_id'] = $user['user_id'];
                            $_SESSION['email'] = $user['email'];
                            $_SESSION['first_name'] = $user['first_name'];
                            $_SESSION['last_name'] = $user['last_name'];
                            $_SESSION['full_name'] = $user['first_name'] . ' ' . $user['last_name'];
                            $_SESSION['role'] = $user['role'];
                            $_SESSION['last_activity'] = time();
                            $_SESSION['login_time'] = date('Y-m-d H:i:s');
                            
                            // Update last login time
                            $update_stmt = $conn->prepare("UPDATE users SET last_login = NOW() WHERE user_id = ?");
                            $update_stmt->bind_param("i", $user['user_id']);
                            $update_stmt->execute();
                            $update_stmt->close();
                            
                            // Set remember me cookie if requested
                            if ($remember_me) {
                                $cookie_value = base64_encode($user['user_id'] . ':' . hash('sha256', $user['password']));
                                setcookie('remember_token', $cookie_value, time() + (86400 * 30), '/'); // 30 days
                            }
                            
                            // Log successful login
                            log_activity('login', "User logged in successfully: {$user['first_name']} {$user['last_name']}");
                            
                            // Redirect based on role
                            switch ($user['role']) {
                                case 'admin':
                                    header('Location: admin/dashboard.php');
                                    break;
                                case 'receptionist':
                                    header('Location: receptionist/dashboard.php');
                                    break;
                                case 'guest':
                                    header('Location: guest/dashboard.php');
                                    break;
                                default:
                                    header('Location: index.php');
                            }
                            exit();
                        }
                    } else {
                        $error_message = 'Email atau password tidak valid.';
                        log_activity('login', "Login failed - invalid password for email: $email");
                    }
                } else {
                    $error_message = 'Email atau password tidak valid.';
                    log_activity('login', "Login failed - user not found for email: $email");
                }
                $stmt->close();
            }
        }
    }
}

// Check for remember me cookie
if (!is_logged_in() && isset($_COOKIE['remember_token'])) {
    $cookie_data = base64_decode($_COOKIE['remember_token']);
    if ($cookie_data) {
        list($user_id, $password_hash) = explode(':', $cookie_data, 2);
        
        $stmt = $conn->prepare("SELECT * FROM users WHERE user_id = ? AND is_active = 1");
        $stmt->bind_param("i", $user_id);
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($result->num_rows === 1) {
            $user = $result->fetch_assoc();
            if (hash_equals(hash('sha256', $user['password']), $password_hash)) {
                // Auto login
                $_SESSION['user_id'] = $user['user_id'];
                $_SESSION['email'] = $user['email'];
                $_SESSION['first_name'] = $user['first_name'];
                $_SESSION['last_name'] = $user['last_name'];
                $_SESSION['full_name'] = $user['first_name'] . ' ' . $user['last_name'];
                $_SESSION['role'] = $user['role'];
                $_SESSION['last_activity'] = time();
                
                log_activity('login', "Auto login via remember token: {$user['first_name']} {$user['last_name']}");
                
                switch ($user['role']) {
                    case 'admin':
                        header('Location: admin/dashboard.php');
                        break;
                    case 'receptionist':
                        header('Location: receptionist/dashboard.php');
                        break;
                    case 'guest':
                        header('Location: guest/dashboard.php');
                        break;
                    default:
                        header('Location: index.php');
                }
                exit();
            }
        }
        $stmt->close();
        // Invalid cookie, remove it
        setcookie('remember_token', '', time() - 3600, '/');
    }
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login - <?php echo APP_NAME; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <style>
        body {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            min-height: 100vh;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }
        
        .login-container {
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 20px;
        }
        
        .login-card {
            background: rgba(255, 255, 255, 0.95);
            backdrop-filter: blur(10px);
            border-radius: 20px;
            box-shadow: 0 15px 35px rgba(0, 0, 0, 0.1);
            padding: 40px;
            max-width: 450px;
            width: 100%;
            border: 1px solid rgba(255, 255, 255, 0.2);
        }
        
        .login-header {
            text-align: center;
            margin-bottom: 30px;
        }
        
        .login-header h1 {
            color: #333;
            font-weight: 700;
            margin-bottom: 10px;
            font-size: 28px;
        }
        
        .login-header p {
            color: #666;
            margin-bottom: 0;
        }
        
        .hotel-icon {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            width: 80px;
            height: 80px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto 20px;
            font-size: 36px;
            box-shadow: 0 8px 20px rgba(0, 0, 0, 0.15);
        }
        
        .form-floating {
            margin-bottom: 20px;
        }
        
        .form-floating > .form-control {
            border: 2px solid #e9ecef;
            border-radius: 10px;
            height: 58px;
            background: rgba(255, 255, 255, 0.9);
            transition: all 0.3s ease;
        }
        
        .form-floating > .form-control:focus {
            border-color: #667eea;
            box-shadow: 0 0 0 0.2rem rgba(102, 126, 234, 0.25);
            background: white;
        }
        
        .form-floating > label {
            color: #666;
            padding-left: 20px;
        }
        
        .password-toggle {
            position: absolute;
            right: 15px;
            top: 50%;
            transform: translateY(-50%);
            background: none;
            border: none;
            color: #666;
            cursor: pointer;
            z-index: 10;
        }
        
        .password-field {
            position: relative;
        }
        
        .btn-login {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            border: none;
            border-radius: 10px;
            padding: 12px;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 1px;
            transition: all 0.3s ease;
            position: relative;
            overflow: hidden;
        }
        
        .btn-login:hover {
            transform: translateY(-2px);
            box-shadow: 0 8px 25px rgba(102, 126, 234, 0.4);
        }
        
        .btn-login:active {
            transform: translateY(0);
        }
        
        .remember-me {
            margin-bottom: 25px;
        }
        
        .form-check-input:checked {
            background-color: #667eea;
            border-color: #667eea;
        }
        
        .alert {
            border-radius: 10px;
            border: none;
            padding: 15px 20px;
            margin-bottom: 25px;
        }
        
        .alert-danger {
            background: linear-gradient(135deg, #ff6b6b 0%, #ee5a52 100%);
            color: white;
        }
        
        .alert-success {
            background: linear-gradient(135deg, #51cf66 0%, #40c057 100%);
            color: white;
        }
        
        .divider {
            text-align: center;
            margin: 30px 0;
            position: relative;
            color: #666;
        }
        
        .divider::before {
            content: '';
            position: absolute;
            top: 50%;
            left: 0;
            right: 0;
            height: 1px;
            background: #ddd;
        }
        
        .divider span {
            background: rgba(255, 255, 255, 0.95);
            padding: 0 20px;
        }
        
        .register-link {
            text-align: center;
            margin-top: 20px;
        }
        
        .register-link a {
            color: #667eea;
            text-decoration: none;
            font-weight: 600;
            transition: color 0.3s ease;
        }
        
        .register-link a:hover {
            color: #764ba2;
        }
        
        .demo-accounts {
            background: rgba(108, 117, 125, 0.1);
            border-radius: 10px;
            padding: 15px;
            margin-top: 25px;
            font-size: 14px;
        }
        
        .demo-accounts h6 {
            color: #495057;
            margin-bottom: 10px;
            font-weight: 600;
        }
        
        .demo-accounts .demo-item {
            display: flex;
            justify-content: space-between;
            margin-bottom: 5px;
            color: #666;
        }
        
        .demo-accounts .demo-item:last-child {
            margin-bottom: 0;
        }
        
        @media (max-width: 576px) {
            .login-card {
                padding: 30px 25px;
                margin: 10px;
            }
            
            .login-header h1 {
                font-size: 24px;
            }
            
            .hotel-icon {
                width: 60px;
                height: 60px;
                font-size: 28px;
            }
        }
        
        .loading {
            display: none;
        }
        
        .btn-login.loading .btn-text {
            display: none;
        }
        
        .btn-login.loading .loading {
            display: inline-block;
        }
    </style>
</head>
<body>
    <div class="login-container">
        <div class="login-card">
            <div class="login-header">
                <div class="hotel-icon">
                    <i class="fas fa-hotel"></i>
                </div>
                <h1><?php echo APP_NAME; ?></h1>
                <p>Silakan login untuk mengakses sistem</p>
            </div>
            
            <?php if (!empty($error_message)): ?>
                <div class="alert alert-danger" role="alert">
                    <i class="fas fa-exclamation-triangle me-2"></i>
                    <?php echo htmlspecialchars($error_message); ?>
                </div>
            <?php endif; ?>
            
            <?php if (!empty($success_message)): ?>
                <div class="alert alert-success" role="alert">
                    <i class="fas fa-check-circle me-2"></i>
                    <?php echo htmlspecialchars($success_message); ?>
                </div>
            <?php endif; ?>
            
            <form method="POST" action="" id="loginForm">
                <input type="hidden" name="csrf_token" value="<?php echo generate_csrf_token(); ?>">
                
                <div class="form-floating">
                    <input type="email" class="form-control" id="email" name="email" 
                           value="<?php echo htmlspecialchars($email); ?>" 
                           placeholder="name@example.com" required>
                    <label for="email"><i class="fas fa-envelope me-2"></i>Email</label>
                </div>
                
                <div class="form-floating password-field">
                    <input type="password" class="form-control" id="password" name="password" 
                           placeholder="Password" required>
                    <label for="password"><i class="fas fa-lock me-2"></i>Password</label>
                    <button type="button" class="password-toggle" onclick="togglePassword()">
                        <i class="fas fa-eye" id="passwordIcon"></i>
                    </button>
                </div>
                
                <div class="form-check remember-me">
                    <input class="form-check-input" type="checkbox" id="remember_me" name="remember_me">
                    <label class="form-check-label" for="remember_me">
                        Ingat saya selama 30 hari
                    </label>
                </div>
                
                <button type="submit" class="btn btn-login btn-lg w-100" id="loginBtn">
                    <span class="btn-text">
                        <i class="fas fa-sign-in-alt me-2"></i>
                        Masuk
                    </span>
                    <span class="loading">
                        <i class="fas fa-spinner fa-spin me-2"></i>
                        Memproses...
                    </span>
                </button>
            </form>
            
            <div class="divider">
                <span>atau</span>
            </div>
            
            <div class="register-link">
                <p class="mb-0">Belum punya akun? 
                    <a href="register.php">Daftar sebagai tamu</a>
                </p>
                <p class="mb-0 mt-2">
                    <a href="index.php">
                        <i class="fas fa-home me-1"></i>Kembali ke Beranda
                    </a>
                </p>
            </div>
            
            <!-- Demo Accounts Information -->
            <div class="demo-accounts">
                <h6><i class="fas fa-info-circle me-2"></i>Akun Demo</h6>
                <div class="demo-item">
                    <span><strong>Admin:</strong></span>
                    <span>admin@hotel.com / password123</span>
                </div>
                <div class="demo-item">
                    <span><strong>Resepsionis:</strong></span>
                    <span>receptionist@hotel.com / password123</span>
                </div>
                <div class="demo-item">
                    <span><strong>Tamu:</strong></span>
                    <span>guest@email.com / password123</span>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Toggle password visibility
        function togglePassword() {
            const passwordField = document.getElementById('password');
            const passwordIcon = document.getElementById('passwordIcon');
            
            if (passwordField.type === 'password') {
                passwordField.type = 'text';
                passwordIcon.classList.remove('fa-eye');
                passwordIcon.classList.add('fa-eye-slash');
            } else {
                passwordField.type = 'password';
                passwordIcon.classList.remove('fa-eye-slash');
                passwordIcon.classList.add('fa-eye');
            }
        }
        
        // Form submission with loading state
        document.getElementById('loginForm').addEventListener('submit', function() {
            const loginBtn = document.getElementById('loginBtn');
            loginBtn.classList.add('loading');
            loginBtn.disabled = true;
        });
        
        // Auto-hide alerts after 5 seconds
        setTimeout(function() {
            const alerts = document.querySelectorAll('.alert');
            alerts.forEach(function(alert) {
                alert.style.transition = 'opacity 0.5s ease';
                alert.style.opacity = '0';
                setTimeout(function() {
                    alert.remove();
                }, 500);
            });
        }, 5000);
        
        // Focus on email field when page loads
        window.addEventListener('load', function() {
            document.getElementById('email').focus();
        });
        
        // Demo account quick fill
        document.addEventListener('DOMContentLoaded', function() {
            const demoItems = document.querySelectorAll('.demo-item');
            demoItems.forEach(function(item) {
                item.style.cursor = 'pointer';
                item.addEventListener('click', function() {
                    const text = this.textContent;
                    const parts = text.split(' / ');
                    if (parts.length === 2) {
                        const email = parts[1].split(' ')[0];
                        document.getElementById('email').value = email;
                        document.getElementById('password').value = 'password123';
                    }
                });
            });
        });
        
        // Keyboard shortcuts
        document.addEventListener('keydown', function(e) {
            // Alt + L to focus on login button
            if (e.altKey && e.key === 'l') {
                e.preventDefault();
                document.getElementById('loginBtn').focus();
            }
        });
    </script>
</body>
</html>
