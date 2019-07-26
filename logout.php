<?php
/**
 * ============================================================================
 * HOTEL RESERVATION SYSTEM - LOGOUT HANDLER
 * ============================================================================
 * Version: 1.0
 * Date: 2019-07-26
 * Description: Handles user logout and session cleanup
 * ============================================================================
 */

// Include configuration
require_once 'config.php';

// Check if user is logged in
if (!is_logged_in()) {
    // If not logged in, redirect to login page
    header('Location: login.php');
    exit();
}

// Get user information for logging before destroying session
$user_name = $_SESSION['full_name'] ?? 'Unknown User';
$user_role = $_SESSION['role'] ?? 'unknown';
$user_id = $_SESSION['user_id'] ?? null;

// Log the logout activity
if ($user_id) {
    log_activity('logout', "User logged out: $user_name ($user_role)");
}

// Remove remember me cookie if it exists
if (isset($_COOKIE['remember_token'])) {
    setcookie('remember_token', '', time() - 3600, '/');
    unset($_COOKIE['remember_token']);
}

// Destroy all session data
session_unset();
session_destroy();

// Start a new session for flash message
session_start();

// Regenerate session ID for security
session_regenerate_id(true);

// Clear any potential session variables
$_SESSION = array();

// Redirect to login page with logout success message
header('Location: login.php?logout=1');
exit();
?>
