<?php
/**
 * ============================================================================
 * HOTEL RESERVATION SYSTEM - DATABASE CONFIGURATION
 * ============================================================================
 * Version: 1.0
 * Date: 2019-07-26
 * Description: Database connection configuration using MySQLi
 * ============================================================================
 */

// Prevent direct access to this file
if (!defined('ALLOW_ACCESS')) {
    define('ALLOW_ACCESS', true);
}

// Start session if not already started
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Set error reporting for development (disable in production)
error_reporting(E_ALL);
ini_set('display_errors', 1);

// ============================================================================
// DATABASE CONFIGURATION
// ============================================================================

// XAMPP MySQL Path Configuration
// When using MySQL commands in terminal, use this path:
// "C:/xampp/mysql/bin/mysql.exe" -u root -p
// "C:/xampp/mysql/bin/mysqldump.exe" -u root -p

// Database connection parameters
define('DB_HOST', 'localhost');           // Database host
define('DB_USERNAME', 'root');            // Database username
define('DB_PASSWORD', '');                // Database password (empty for XAMPP default)
define('DB_NAME', 'hotel_reservation_db'); // Database name
define('DB_CHARSET', 'utf8mb4');          // Character set

// ============================================================================
// APPLICATION CONFIGURATION
// ============================================================================

// Application settings
define('APP_NAME', 'Hotel Reservation System');
define('APP_VERSION', '1.0');
define('APP_URL', 'http://localhost/hotel-reservation-system');
define('TIMEZONE', 'Asia/Jakarta');

// Set timezone
date_default_timezone_set(TIMEZONE);

// Security settings
define('SESSION_TIMEOUT', 1800); // 30 minutes in seconds
define('PASSWORD_MIN_LENGTH', 8);
define('MAX_LOGIN_ATTEMPTS', 5);

// File upload settings
define('UPLOAD_MAX_SIZE', 10 * 1024 * 1024); // 10MB in bytes
define('ALLOWED_IMAGE_TYPES', ['jpg', 'jpeg', 'png', 'gif']);
define('UPLOAD_PATH', __DIR__ . '/uploads/');

// ============================================================================
// DATABASE CONNECTION CLASS
// ============================================================================

class DatabaseConnection {
    private static $instance = null;
    private $connection;
    private $host;
    private $username;
    private $password;
    private $database;
    
    /**
     * Private constructor to prevent direct instantiation
     */
    private function __construct() {
        $this->host = DB_HOST;
        $this->username = DB_USERNAME;
        $this->password = DB_PASSWORD;
        $this->database = DB_NAME;
        
        $this->connect();
    }
    
    /**
     * Get singleton instance of database connection
     * @return DatabaseConnection
     */
    public static function getInstance() {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }
    
    /**
     * Establish database connection
     */
    private function connect() {
        try {
            // Create MySQLi connection
            $this->connection = new mysqli(
                $this->host,
                $this->username,
                $this->password,
                $this->database
            );
            
            // Check for connection errors
            if ($this->connection->connect_error) {
                throw new Exception("Connection failed: " . $this->connection->connect_error);
            }
            
            // Set charset
            if (!$this->connection->set_charset(DB_CHARSET)) {
                throw new Exception("Error setting charset: " . $this->connection->error);
            }
            
            // Set SQL mode for better data integrity
            $this->connection->query("SET sql_mode = 'STRICT_TRANS_TABLES,NO_ZERO_DATE,NO_ZERO_IN_DATE,ERROR_FOR_DIVISION_BY_ZERO'");
            
        } catch (Exception $e) {
            $this->handleConnectionError($e->getMessage());
        }
    }
    
    /**
     * Get database connection object
     * @return mysqli
     */
    public function getConnection() {
        // Check if connection is still alive
        if (!$this->connection || !$this->connection->ping()) {
            $this->connect();
        }
        return $this->connection;
    }
    
    /**
     * Handle connection errors
     * @param string $error_message
     */
    private function handleConnectionError($error_message) {
        // Log error for debugging
        error_log("Database Connection Error: " . $error_message);
        
        // Display user-friendly error message
        $error_display = "
        <!DOCTYPE html>
        <html lang='id'>
        <head>
            <meta charset='UTF-8'>
            <meta name='viewport' content='width=device-width, initial-scale=1.0'>
            <title>Database Connection Error</title>
            <style>
                body { 
                    font-family: Arial, sans-serif; 
                    background-color: #f8f9fa; 
                    margin: 0; 
                    padding: 20px; 
                }
                .error-container { 
                    max-width: 600px; 
                    margin: 50px auto; 
                    background: white; 
                    padding: 30px; 
                    border-radius: 8px; 
                    box-shadow: 0 2px 10px rgba(0,0,0,0.1); 
                }
                .error-icon { 
                    font-size: 48px; 
                    color: #dc3545; 
                    text-align: center; 
                    margin-bottom: 20px; 
                }
                .error-title { 
                    font-size: 24px; 
                    color: #dc3545; 
                    text-align: center; 
                    margin-bottom: 20px; 
                }
                .error-message { 
                    color: #666; 
                    text-align: center; 
                    line-height: 1.6; 
                    margin-bottom: 30px; 
                }
                .troubleshooting { 
                    background-color: #f8f9fa; 
                    padding: 20px; 
                    border-radius: 4px; 
                    margin-top: 20px; 
                }
                .troubleshooting h4 { 
                    color: #333; 
                    margin-top: 0; 
                }
                .troubleshooting ul { 
                    color: #666; 
                    padding-left: 20px; 
                }
                .troubleshooting li { 
                    margin-bottom: 8px; 
                }
            </style>
        </head>
        <body>
            <div class='error-container'>
                <div class='error-icon'>⚠️</div>
                <h1 class='error-title'>Database Connection Error</h1>
                <p class='error-message'>
                    Maaf, sistem tidak dapat terhubung ke database saat ini. 
                    Silakan coba lagi dalam beberapa saat atau hubungi administrator sistem.
                </p>
                
                <div class='troubleshooting'>
                    <h4>Troubleshooting (untuk developer):</h4>
                    <ul>
                        <li>Pastikan MySQL server sudah berjalan</li>
                        <li>Periksa konfigurasi database di config.php</li>
                        <li>Pastikan database '" . DB_NAME . "' sudah dibuat</li>
                        <li>Periksa username dan password database</li>
                        <li>Import file database/schema.sql jika belum</li>
                    </ul>
                    <p><strong>Error Detail:</strong> " . htmlspecialchars($error_message) . "</p>
                </div>
            </div>
        </body>
        </html>";
        
        die($error_display);
    }
    
    /**
     * Close database connection
     */
    public function close() {
        if ($this->connection) {
            $this->connection->close();
            $this->connection = null;
        }
    }
    
    /**
     * Prevent cloning
     */
    private function __clone() {}
    
    /**
     * Prevent unserialization
     */
    public function __wakeup() {
        throw new Exception("Cannot unserialize singleton");
    }
}

// ============================================================================
// GLOBAL DATABASE CONNECTION
// ============================================================================

// Get database connection instance
$db_instance = DatabaseConnection::getInstance();
$conn = $db_instance->getConnection();

// ============================================================================
// UTILITY FUNCTIONS
// ============================================================================

/**
 * Sanitize input data
 * @param string $data
 * @return string
 */
function sanitize_input($data) {
    global $conn;
    $data = trim($data);
    $data = stripslashes($data);
    $data = htmlspecialchars($data);
    return $conn->real_escape_string($data);
}

/**
 * Check if user is logged in
 * @return bool
 */
function is_logged_in() {
    return isset($_SESSION['user_id']) && !empty($_SESSION['user_id']);
}

/**
 * Check user role
 * @param string $required_role
 * @return bool
 */
function check_role($required_role) {
    if (!is_logged_in()) {
        return false;
    }
    
    $user_role = $_SESSION['role'] ?? '';
    
    // Admin has access to everything
    if ($user_role === 'admin') {
        return true;
    }
    
    // Check specific role
    return $user_role === $required_role;
}

/**
 * Redirect to login if not authenticated
 * @param string $required_role
 */
function require_auth($required_role = null) {
    if (!is_logged_in()) {
        header('Location: ' . APP_URL . '/login.php');
        exit();
    }
    
    if ($required_role && !check_role($required_role)) {
        header('Location: ' . APP_URL . '/unauthorized.php');
        exit();
    }
}

/**
 * Generate CSRF token
 * @return string
 */
function generate_csrf_token() {
    if (!isset($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

/**
 * Verify CSRF token
 * @param string $token
 * @return bool
 */
function verify_csrf_token($token) {
    return isset($_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'], $token);
}

/**
 * Log activity to database
 * @param string $action
 * @param string $description
 * @param string $table_name
 * @param int $record_id
 */
function log_activity($action, $description, $table_name = null, $record_id = null) {
    global $conn;
    
    $user_id = $_SESSION['user_id'] ?? null;
    $ip_address = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
    $user_agent = $_SERVER['HTTP_USER_AGENT'] ?? '';
    $session_id = session_id();
    
    $stmt = $conn->prepare("
        INSERT INTO activity_logs (user_id, action, table_name, record_id, description, ip_address, user_agent) 
        VALUES (?, ?, ?, ?, ?, ?, ?)
    ");
    
    if ($stmt) {
        $stmt->bind_param("isissss", $user_id, $action, $table_name, $record_id, $description, $ip_address, $user_agent);
        $stmt->execute();
        $stmt->close();
    }
}

/**
 * Format currency (Indonesian Rupiah)
 * @param float $amount
 * @return string
 */
function format_currency($amount) {
    return 'Rp ' . number_format($amount, 0, ',', '.');
}

/**
 * Format date for display
 * @param string $date
 * @param string $format
 * @return string
 */
function format_date($date, $format = 'd F Y') {
    if (empty($date) || $date === '0000-00-00') {
        return '-';
    }
    
    $months = [
        'January' => 'Januari', 'February' => 'Februari', 'March' => 'Maret',
        'April' => 'April', 'May' => 'Mei', 'June' => 'Juni',
        'July' => 'Juli', 'August' => 'Agustus', 'September' => 'September',
        'October' => 'Oktober', 'November' => 'November', 'December' => 'Desember'
    ];
    
    $formatted = date($format, strtotime($date));
    return strtr($formatted, $months);
}

/**
 * Get booking status badge HTML
 * @param string $status
 * @return string
 */
function get_status_badge($status) {
    $badges = [
        'pending' => '<span class="badge bg-warning">Pending</span>',
        'confirmed' => '<span class="badge bg-success">Confirmed</span>',
        'checked-in' => '<span class="badge bg-primary">Checked In</span>',
        'checked-out' => '<span class="badge bg-secondary">Checked Out</span>',
        'cancelled' => '<span class="badge bg-danger">Cancelled</span>',
        'no-show' => '<span class="badge bg-dark">No Show</span>'
    ];
    
    return $badges[$status] ?? '<span class="badge bg-secondary">' . ucfirst($status) . '</span>';
}

/**
 * Check session timeout
 */
function check_session_timeout() {
    if (is_logged_in()) {
        $last_activity = $_SESSION['last_activity'] ?? 0;
        $current_time = time();
        
        if (($current_time - $last_activity) > SESSION_TIMEOUT) {
            session_destroy();
            header('Location: ' . APP_URL . '/login.php?timeout=1');
            exit();
        }
        
        $_SESSION['last_activity'] = $current_time;
    }
}

// ============================================================================
// AUTO-EXECUTION
// ============================================================================

// Check session timeout on every page load
check_session_timeout();

// Set headers for security
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('X-XSS-Protection: 1; mode=block');

// ============================================================================
// DATABASE CONNECTION TEST (Development Only)
// ============================================================================

/**
 * Test database connection (for development/debugging)
 * Uncomment the lines below to test connection
 */
/*
if (isset($_GET['test_db']) && $_GET['test_db'] === '1') {
    echo "<h3>Database Connection Test</h3>";
    
    try {
        $result = $conn->query("SELECT COUNT(*) as total_users FROM users");
        if ($result) {
            $row = $result->fetch_assoc();
            echo "<p style='color: green;'>✅ Database connection successful!</p>";
            echo "<p>Total users in database: " . $row['total_users'] . "</p>";
            echo "<p>Server info: " . $conn->server_info . "</p>";
            echo "<p>Host info: " . $conn->host_info . "</p>";
        }
    } catch (Exception $e) {
        echo "<p style='color: red;'>❌ Database query failed: " . $e->getMessage() . "</p>";
    }
    
    exit();
}
*/

// ============================================================================
// END OF CONFIGURATION FILE
// ============================================================================

// Success message for inclusion (only shown when directly accessed)
if (basename($_SERVER['PHP_SELF']) === 'config.php') {
    echo "
    <!DOCTYPE html>
    <html lang='id'>
    <head>
        <meta charset='UTF-8'>
        <meta name='viewport' content='width=device-width, initial-scale=1.0'>
        <title>" . APP_NAME . " - Configuration</title>
        <style>
            body { font-family: Arial, sans-serif; margin: 50px; background-color: #f8f9fa; }
            .container { max-width: 600px; margin: 0 auto; background: white; padding: 30px; border-radius: 8px; box-shadow: 0 2px 10px rgba(0,0,0,0.1); }
            .success { color: #28a745; text-align: center; }
            .info { background-color: #e9ecef; padding: 15px; border-radius: 4px; margin: 20px 0; }
            .badge { background-color: #007bff; color: white; padding: 2px 8px; border-radius: 3px; font-size: 12px; }
        </style>
    </head>
    <body>
        <div class='container'>
            <h1 class='success'>✅ Database Configuration Loaded Successfully!</h1>
            <div class='info'>
                <h3>System Information:</h3>
                <p><strong>Application:</strong> " . APP_NAME . " <span class='badge'>v" . APP_VERSION . "</span></p>
                <p><strong>Database:</strong> " . DB_NAME . "</p>
                <p><strong>Host:</strong> " . DB_HOST . "</p>
                <p><strong>Charset:</strong> " . DB_CHARSET . "</p>
                <p><strong>Timezone:</strong> " . TIMEZONE . "</p>
                <p><strong>Current Time:</strong> " . date('Y-m-d H:i:s') . "</p>
            </div>
            <p style='text-align: center; color: #666;'>
                <a href='index.php'>← Kembali ke Halaman Utama</a> | 
                <a href='?test_db=1'>Test Database Connection</a>
            </p>
        </div>
    </body>
    </html>";
}
?>
