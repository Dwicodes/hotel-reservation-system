<?php
/**
 * ============================================================================
 * HOTEL RESERVATION SYSTEM - REGISTRATION PAGE
 * ============================================================================
 * Version: 1.0
 * Date: 2019-07-26
 * Description: Guest registration form and processing
 * ============================================================================
 */

// Include configuration
require_once 'config.php';

// Initialize variables
$error_message = '';
$success_message = '';
$form_data = [
    'first_name' => '',
    'last_name' => '',
    'email' => '',
    'phone' => ''
];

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

// Process registration form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Verify CSRF token
    if (!verify_csrf_token($_POST['csrf_token'] ?? '')) {
        $error_message = 'Invalid security token. Please try again.';
    } else {
        // Get and sanitize form data
        $form_data['first_name'] = sanitize_input($_POST['first_name'] ?? '');
        $form_data['last_name'] = sanitize_input($_POST['last_name'] ?? '');
        $form_data['email'] = sanitize_input($_POST['email'] ?? '');
        $form_data['phone'] = sanitize_input($_POST['phone'] ?? '');
        $password = $_POST['password'] ?? '';
        $confirm_password = $_POST['confirm_password'] ?? '';
        $agree_terms = isset($_POST['agree_terms']);
        
        // Validate input
        $validation_errors = [];
        
        // Validate first name
        if (empty($form_data['first_name'])) {
            $validation_errors[] = 'Nama depan tidak boleh kosong.';
        } elseif (strlen($form_data['first_name']) < 2) {
            $validation_errors[] = 'Nama depan minimal 2 karakter.';
        } elseif (!preg_match("/^[a-zA-Z\s]+$/", $form_data['first_name'])) {
            $validation_errors[] = 'Nama depan hanya boleh berisi huruf dan spasi.';
        }
        
        // Validate last name
        if (empty($form_data['last_name'])) {
            $validation_errors[] = 'Nama belakang tidak boleh kosong.';
        } elseif (strlen($form_data['last_name']) < 2) {
            $validation_errors[] = 'Nama belakang minimal 2 karakter.';
        } elseif (!preg_match("/^[a-zA-Z\s]+$/", $form_data['last_name'])) {
            $validation_errors[] = 'Nama belakang hanya boleh berisi huruf dan spasi.';
        }
        
        // Validate email
        if (empty($form_data['email'])) {
            $validation_errors[] = 'Email tidak boleh kosong.';
        } elseif (!filter_var($form_data['email'], FILTER_VALIDATE_EMAIL)) {
            $validation_errors[] = 'Format email tidak valid.';
        } else {
            // Check if email already exists
            $stmt = $conn->prepare("SELECT user_id FROM users WHERE email = ?");
            $stmt->bind_param("s", $form_data['email']);
            $stmt->execute();
            $result = $stmt->get_result();
            if ($result->num_rows > 0) {
                $validation_errors[] = 'Email sudah terdaftar. Silakan gunakan email lain atau login.';
            }
            $stmt->close();
        }
        
        // Validate phone
        if (empty($form_data['phone'])) {
            $validation_errors[] = 'Nomor telepon tidak boleh kosong.';
        } elseif (!preg_match("/^[\+]?[0-9\-\s\(\)]{10,15}$/", $form_data['phone'])) {
            $validation_errors[] = 'Format nomor telepon tidak valid (10-15 digit).';
        } else {
            // Check if phone already exists
            $stmt = $conn->prepare("SELECT user_id FROM users WHERE phone = ?");
            $stmt->bind_param("s", $form_data['phone']);
            $stmt->execute();
            $result = $stmt->get_result();
            if ($result->num_rows > 0) {
                $validation_errors[] = 'Nomor telepon sudah terdaftar.';
            }
            $stmt->close();
        }
        
        // Validate password
        if (empty($password)) {
            $validation_errors[] = 'Password tidak boleh kosong.';
        } elseif (strlen($password) < 6) {
            $validation_errors[] = 'Password minimal 6 karakter.';
        } elseif (!preg_match("/^(?=.*[a-z])(?=.*[A-Z])(?=.*\d).*$/", $password)) {
            $validation_errors[] = 'Password harus mengandung huruf kecil, huruf besar, dan angka.';
        }
        
        // Validate confirm password
        if (empty($confirm_password)) {
            $validation_errors[] = 'Konfirmasi password tidak boleh kosong.';
        } elseif ($password !== $confirm_password) {
            $validation_errors[] = 'Password dan konfirmasi password tidak sama.';
        }
        
        // Validate terms agreement
        if (!$agree_terms) {
            $validation_errors[] = 'Anda harus menyetujui syarat dan ketentuan.';
        }
        
        // If no validation errors, proceed with registration
        if (empty($validation_errors)) {
            // Hash password
            $hashed_password = password_hash($password, PASSWORD_DEFAULT);
            
            // Generate email verification token
            $verification_token = bin2hex(random_bytes(32));
            
            // Insert user into database
            $stmt = $conn->prepare("
                INSERT INTO users (first_name, last_name, email, phone, password, role, created_at) 
                VALUES (?, ?, ?, ?, ?, 'guest', NOW())
            ");
            $stmt->bind_param(
                "sssss",
                $form_data['first_name'],
                $form_data['last_name'],
                $form_data['email'],
                $form_data['phone'],
                $hashed_password
            );
            
            if ($stmt->execute()) {
                $user_id = $conn->insert_id;
                $stmt->close();
                
                // Log successful registration
                log_activity('register', "New guest registered: {$form_data['first_name']} {$form_data['last_name']} ({$form_data['email']})", 'users', $user_id);
                
                // In a real application, you would send an email verification here
                // For demo purposes, we'll auto-verify the email
                $verify_stmt = $conn->prepare("UPDATE users SET email_verified = 1 WHERE user_id = ?");
                $verify_stmt->bind_param("i", $user_id);
                $verify_stmt->execute();
                $verify_stmt->close();
                
                // Redirect to login with success message
                header('Location: login.php?registered=1');
                exit();
            } else {
                $error_message = 'Terjadi kesalahan saat mendaftarkan akun. Silakan coba lagi.';
                $stmt->close();
            }
        } else {
            $error_message = implode('<br>', $validation_errors);
        }
    }
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Registrasi - <?php echo APP_NAME; ?></title>
    <meta name="description" content="Daftar sebagai tamu di <?php echo APP_NAME; ?>">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <style>
        body {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            min-height: 100vh;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }
        
        .register-container {
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 20px;
        }
        
        .register-card {
            background: rgba(255, 255, 255, 0.95);
            backdrop-filter: blur(10px);
            border-radius: 20px;
            box-shadow: 0 15px 35px rgba(0, 0, 0, 0.1);
            padding: 40px;
            max-width: 500px;
            width: 100%;
            border: 1px solid rgba(255, 255, 255, 0.2);
        }
        
        .register-header {
            text-align: center;
            margin-bottom: 30px;
        }
        
        .register-header h1 {
            color: #333;
            font-weight: 700;
            margin-bottom: 10px;
            font-size: 28px;
        }
        
        .register-header p {
            color: #666;
            margin-bottom: 0;
        }
        
        .user-icon {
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
        
        .form-floating > .form-control.is-invalid {
            border-color: #dc3545;
        }
        
        .form-floating > .form-control.is-valid {
            border-color: #28a745;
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
        
        .btn-register {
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
        
        .btn-register:hover {
            transform: translateY(-2px);
            box-shadow: 0 8px 25px rgba(102, 126, 234, 0.4);
        }
        
        .btn-register:active {
            transform: translateY(0);
        }
        
        .terms-checkbox {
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
        
        .login-link {
            text-align: center;
            margin-top: 20px;
        }
        
        .login-link a {
            color: #667eea;
            text-decoration: none;
            font-weight: 600;
            transition: color 0.3s ease;
        }
        
        .login-link a:hover {
            color: #764ba2;
        }
        
        .password-requirements {
            font-size: 12px;
            color: #666;
            margin-top: 5px;
            margin-bottom: 15px;
        }
        
        .password-requirements ul {
            margin: 5px 0;
            padding-left: 20px;
        }
        
        .password-requirements li {
            margin-bottom: 2px;
        }
        
        .password-requirements .valid {
            color: #28a745;
        }
        
        .password-requirements .invalid {
            color: #dc3545;
        }
        
        @media (max-width: 576px) {
            .register-card {
                padding: 30px 25px;
                margin: 10px;
            }
            
            .register-header h1 {
                font-size: 24px;
            }
            
            .user-icon {
                width: 60px;
                height: 60px;
                font-size: 28px;
            }
        }
        
        .loading {
            display: none;
        }
        
        .btn-register.loading .btn-text {
            display: none;
        }
        
        .btn-register.loading .loading {
            display: inline-block;
        }
        
        .form-row {
            display: flex;
            gap: 15px;
        }
        
        .form-row .form-floating {
            flex: 1;
        }
        
        @media (max-width: 576px) {
            .form-row {
                flex-direction: column;
                gap: 0;
            }
        }
    </style>
</head>
<body>
    <div class="register-container">
        <div class="register-card">
            <div class="register-header">
                <div class="user-icon">
                    <i class="fas fa-user-plus"></i>
                </div>
                <h1>Daftar Akun Tamu</h1>
                <p>Daftar untuk melakukan reservasi kamar hotel</p>
            </div>
            
            <?php if (!empty($error_message)): ?>
                <div class="alert alert-danger" role="alert">
                    <i class="fas fa-exclamation-triangle me-2"></i>
                    <?php echo $error_message; ?>
                </div>
            <?php endif; ?>
            
            <?php if (!empty($success_message)): ?>
                <div class="alert alert-success" role="alert">
                    <i class="fas fa-check-circle me-2"></i>
                    <?php echo htmlspecialchars($success_message); ?>
                </div>
            <?php endif; ?>
            
            <form method="POST" action="" id="registerForm" novalidate>
                <input type="hidden" name="csrf_token" value="<?php echo generate_csrf_token(); ?>">
                
                <!-- Name Fields -->
                <div class="form-row">
                    <div class="form-floating">
                        <input type="text" class="form-control" id="first_name" name="first_name" 
                               value="<?php echo htmlspecialchars($form_data['first_name']); ?>" 
                               placeholder="Nama Depan" required>
                        <label for="first_name"><i class="fas fa-user me-2"></i>Nama Depan</label>
                        <div class="invalid-feedback">
                            Nama depan minimal 2 karakter, hanya huruf dan spasi.
                        </div>
                    </div>
                    
                    <div class="form-floating">
                        <input type="text" class="form-control" id="last_name" name="last_name" 
                               value="<?php echo htmlspecialchars($form_data['last_name']); ?>" 
                               placeholder="Nama Belakang" required>
                        <label for="last_name"><i class="fas fa-user me-2"></i>Nama Belakang</label>
                        <div class="invalid-feedback">
                            Nama belakang minimal 2 karakter, hanya huruf dan spasi.
                        </div>
                    </div>
                </div>
                
                <!-- Email Field -->
                <div class="form-floating">
                    <input type="email" class="form-control" id="email" name="email" 
                           value="<?php echo htmlspecialchars($form_data['email']); ?>" 
                           placeholder="name@example.com" required>
                    <label for="email"><i class="fas fa-envelope me-2"></i>Email</label>
                    <div class="invalid-feedback">
                        Masukkan alamat email yang valid.
                    </div>
                </div>
                
                <!-- Phone Field -->
                <div class="form-floating">
                    <input type="tel" class="form-control" id="phone" name="phone" 
                           value="<?php echo htmlspecialchars($form_data['phone']); ?>" 
                           placeholder="081234567890" required>
                    <label for="phone"><i class="fas fa-phone me-2"></i>Nomor Telepon</label>
                    <div class="invalid-feedback">
                        Masukkan nomor telepon yang valid (10-15 digit).
                    </div>
                </div>
                
                <!-- Password Field -->
                <div class="form-floating password-field">
                    <input type="password" class="form-control" id="password" name="password" 
                           placeholder="Password" required>
                    <label for="password"><i class="fas fa-lock me-2"></i>Password</label>
                    <button type="button" class="password-toggle" onclick="togglePassword('password')">
                        <i class="fas fa-eye" id="passwordIcon"></i>
                    </button>
                    <div class="invalid-feedback">
                        Password tidak memenuhi kriteria yang diperlukan.
                    </div>
                </div>
                
                <!-- Password Requirements -->
                <div class="password-requirements" id="passwordRequirements">
                    <small>Password harus memenuhi kriteria berikut:</small>
                    <ul>
                        <li id="length" class="invalid">Minimal 6 karakter</li>
                        <li id="lowercase" class="invalid">Mengandung huruf kecil (a-z)</li>
                        <li id="uppercase" class="invalid">Mengandung huruf besar (A-Z)</li>
                        <li id="number" class="invalid">Mengandung angka (0-9)</li>
                    </ul>
                </div>
                
                <!-- Confirm Password Field -->
                <div class="form-floating password-field">
                    <input type="password" class="form-control" id="confirm_password" name="confirm_password" 
                           placeholder="Konfirmasi Password" required>
                    <label for="confirm_password"><i class="fas fa-lock me-2"></i>Konfirmasi Password</label>
                    <button type="button" class="password-toggle" onclick="togglePassword('confirm_password')">
                        <i class="fas fa-eye" id="confirmPasswordIcon"></i>
                    </button>
                    <div class="invalid-feedback">
                        Password dan konfirmasi password tidak sama.
                    </div>
                </div>
                
                <!-- Terms and Conditions -->
                <div class="form-check terms-checkbox">
                    <input class="form-check-input" type="checkbox" id="agree_terms" name="agree_terms" required>
                    <label class="form-check-label" for="agree_terms">
                        Saya menyetujui <a href="#" class="text-decoration-none">syarat dan ketentuan</a> 
                        serta <a href="#" class="text-decoration-none">kebijakan privasi</a>
                    </label>
                    <div class="invalid-feedback">
                        Anda harus menyetujui syarat dan ketentuan.
                    </div>
                </div>
                
                <!-- Submit Button -->
                <button type="submit" class="btn btn-register btn-lg w-100" id="registerBtn">
                    <span class="btn-text">
                        <i class="fas fa-user-plus me-2"></i>
                        Daftar Sekarang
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
            
            <div class="login-link">
                <p class="mb-0">Sudah punya akun? 
                    <a href="login.php">Login di sini</a>
                </p>
                <p class="mb-0 mt-2">
                    <a href="index.php">
                        <i class="fas fa-home me-1"></i>Kembali ke Beranda
                    </a>
                </p>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Toggle password visibility
        function togglePassword(fieldId) {
            const passwordField = document.getElementById(fieldId);
            const iconElement = fieldId === 'password' ? 
                document.getElementById('passwordIcon') : 
                document.getElementById('confirmPasswordIcon');
            
            if (passwordField.type === 'password') {
                passwordField.type = 'text';
                iconElement.classList.remove('fa-eye');
                iconElement.classList.add('fa-eye-slash');
            } else {
                passwordField.type = 'password';
                iconElement.classList.remove('fa-eye-slash');
                iconElement.classList.add('fa-eye');
            }
        }
        
        // Real-time password validation
        document.getElementById('password').addEventListener('input', function() {
            const password = this.value;
            const requirements = {
                length: password.length >= 6,
                lowercase: /[a-z]/.test(password),
                uppercase: /[A-Z]/.test(password),
                number: /\d/.test(password)
            };
            
            for (const [requirement, met] of Object.entries(requirements)) {
                const element = document.getElementById(requirement);
                if (met) {
                    element.classList.remove('invalid');
                    element.classList.add('valid');
                } else {
                    element.classList.remove('valid');
                    element.classList.add('invalid');
                }
            }
            
            // Update field validation
            const allMet = Object.values(requirements).every(met => met);
            if (allMet) {
                this.classList.remove('is-invalid');
                this.classList.add('is-valid');
            } else if (password.length > 0) {
                this.classList.remove('is-valid');
                this.classList.add('is-invalid');
            }
        });
        
        // Confirm password validation
        document.getElementById('confirm_password').addEventListener('input', function() {
            const password = document.getElementById('password').value;
            const confirmPassword = this.value;
            
            if (confirmPassword.length > 0) {
                if (password === confirmPassword) {
                    this.classList.remove('is-invalid');
                    this.classList.add('is-valid');
                } else {
                    this.classList.remove('is-valid');
                    this.classList.add('is-invalid');
                }
            }
        });
        
        // Name validation
        function validateName(fieldId) {
            const field = document.getElementById(fieldId);
            const value = field.value.trim();
            const isValid = value.length >= 2 && /^[a-zA-Z\s]+$/.test(value);
            
            if (value.length > 0) {
                if (isValid) {
                    field.classList.remove('is-invalid');
                    field.classList.add('is-valid');
                } else {
                    field.classList.remove('is-valid');
                    field.classList.add('is-invalid');
                }
            }
        }
        
        document.getElementById('first_name').addEventListener('input', function() {
            validateName('first_name');
        });
        
        document.getElementById('last_name').addEventListener('input', function() {
            validateName('last_name');
        });
        
        // Email validation
        document.getElementById('email').addEventListener('input', function() {
            const email = this.value;
            const isValid = /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email);
            
            if (email.length > 0) {
                if (isValid) {
                    this.classList.remove('is-invalid');
                    this.classList.add('is-valid');
                } else {
                    this.classList.remove('is-valid');
                    this.classList.add('is-invalid');
                }
            }
        });
        
        // Phone validation
        document.getElementById('phone').addEventListener('input', function() {
            const phone = this.value;
            const isValid = /^[\+]?[0-9\-\s\(\)]{10,15}$/.test(phone);
            
            if (phone.length > 0) {
                if (isValid) {
                    this.classList.remove('is-invalid');
                    this.classList.add('is-valid');
                } else {
                    this.classList.remove('is-valid');
                    this.classList.add('is-invalid');
                }
            }
        });
        
        // Form submission with loading state
        document.getElementById('registerForm').addEventListener('submit', function(e) {
            const registerBtn = document.getElementById('registerBtn');
            registerBtn.classList.add('loading');
            registerBtn.disabled = true;
            
            // Validate form before submission
            const form = this;
            if (!form.checkValidity()) {
                e.preventDefault();
                e.stopPropagation();
                registerBtn.classList.remove('loading');
                registerBtn.disabled = false;
            }
            
            form.classList.add('was-validated');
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
        }, 8000);
        
        // Focus on first name field when page loads
        window.addEventListener('load', function() {
            document.getElementById('first_name').focus();
        });
        
        // Format phone number input
        document.getElementById('phone').addEventListener('input', function() {
            let value = this.value.replace(/\D/g, ''); // Remove non-digits
            
            // Format Indonesian phone numbers
            if (value.startsWith('62')) {
                value = '+' + value;
            } else if (value.startsWith('0')) {
                value = '+62' + value.substring(1);
            } else if (value.length > 0 && !value.startsWith('+')) {
                value = '+62' + value;
            }
            
            this.value = value;
        });
        
        // Keyboard shortcuts
        document.addEventListener('keydown', function(e) {
            // Alt + R to focus on register button
            if (e.altKey && e.key === 'r') {
                e.preventDefault();
                document.getElementById('registerBtn').focus();
            }
        });
        
        // Form field animations
        document.querySelectorAll('.form-control').forEach(function(input) {
            input.addEventListener('focus', function() {
                this.parentElement.style.transform = 'scale(1.02)';
            });
            
            input.addEventListener('blur', function() {
                this.parentElement.style.transform = 'scale(1)';
            });
        });
    </script>
</body>
</html>
