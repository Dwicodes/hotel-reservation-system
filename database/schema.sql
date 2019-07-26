-- ============================================================================
-- HOTEL RESERVATION SYSTEM - FINAL CONSOLIDATED DATABASE SCHEMA
-- ============================================================================
-- Project: Hotel Reservation System
-- Version: 1.0 FINAL
-- Date: 2019-07-26
-- Description: Consolidated database schema combining all SQL files
-- Compatible with: MariaDB 10.4+ / MySQL 8.0+ / phpMyAdmin
-- Engine: InnoDB with utf8mb4 charset
-- ============================================================================

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
SET AUTOCOMMIT = 0;
START TRANSACTION;
SET time_zone = "+00:00";

/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

-- ============================================================================
-- DATABASE CREATION
-- ============================================================================

CREATE DATABASE IF NOT EXISTS `hotel_reservation_db` DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE `hotel_reservation_db`;

-- Drop existing tables in correct order (respecting foreign keys)
SET FOREIGN_KEY_CHECKS = 0;
DROP TABLE IF EXISTS `activity_logs`;
DROP TABLE IF EXISTS `payments`;
DROP TABLE IF EXISTS `check_in_out`;
DROP TABLE IF EXISTS `bookings`;
DROP TABLE IF EXISTS `rooms`;
DROP TABLE IF EXISTS `room_types`;
DROP TABLE IF EXISTS `users`;
SET FOREIGN_KEY_CHECKS = 1;

-- ============================================================================
-- TABLE STRUCTURE FOR `users`
-- Purpose: Store all user information (admin, receptionist, guest)
-- ============================================================================

CREATE TABLE `users` (
  `user_id` int(11) NOT NULL AUTO_INCREMENT,
  `username` varchar(50) NOT NULL,
  `email` varchar(100) NOT NULL,
  `password` varchar(255) NOT NULL,
  `first_name` varchar(50) NOT NULL,
  `last_name` varchar(50) NOT NULL,
  `phone` varchar(20) DEFAULT NULL,
  `address` text DEFAULT NULL,
  `role` enum('admin','receptionist','guest') NOT NULL DEFAULT 'guest',
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `email_verified` tinyint(1) NOT NULL DEFAULT 0,
  `last_login` datetime DEFAULT NULL,
  `failed_login_attempts` int(11) NOT NULL DEFAULT 0,
  `locked_until` datetime DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`user_id`),
  UNIQUE KEY `username` (`username`),
  UNIQUE KEY `email` (`email`),
  KEY `idx_role` (`role`),
  KEY `idx_is_active` (`is_active`),
  KEY `idx_email_verified` (`email_verified`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- TABLE STRUCTURE FOR `room_types`
-- Purpose: Define different types of rooms available
-- ============================================================================

CREATE TABLE `room_types` (
  `type_id` int(11) NOT NULL AUTO_INCREMENT,
  `type_name` varchar(50) NOT NULL,
  `description` text DEFAULT NULL,
  `base_price` decimal(10,2) NOT NULL,
  `max_guests` int(11) NOT NULL DEFAULT 2,
  `size_sqm` int(11) DEFAULT NULL,
  `bed_type` varchar(50) DEFAULT NULL,
  `amenities` text DEFAULT NULL,
  `image_url` varchar(255) DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`type_id`),
  UNIQUE KEY `type_name` (`type_name`),
  KEY `idx_is_active` (`is_active`),
  KEY `idx_max_guests` (`max_guests`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- TABLE STRUCTURE FOR `rooms`
-- Purpose: Store room inventory and status
-- ============================================================================

CREATE TABLE `rooms` (
  `room_id` int(11) NOT NULL AUTO_INCREMENT,
  `room_number` varchar(10) NOT NULL,
  `type_id` int(11) NOT NULL,
  `floor` int(11) DEFAULT NULL,
  `status` enum('available','occupied','maintenance','cleaning') NOT NULL DEFAULT 'available',
  `price_per_night` decimal(10,2) DEFAULT NULL,
  `description` text DEFAULT NULL,
  `last_cleaned` datetime DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`room_id`),
  UNIQUE KEY `room_number` (`room_number`),
  KEY `type_id` (`type_id`),
  KEY `idx_status` (`status`),
  KEY `idx_floor` (`floor`),
  CONSTRAINT `rooms_ibfk_1` FOREIGN KEY (`type_id`) REFERENCES `room_types` (`type_id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- TABLE STRUCTURE FOR `bookings`
-- Purpose: Core booking management with all booking-related fields
-- ============================================================================

CREATE TABLE `bookings` (
  `booking_id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL,
  `room_id` int(11) NOT NULL,
  `booking_reference` varchar(20) NOT NULL,
  `booking_number` varchar(20) DEFAULT NULL,
  `check_in_date` date NOT NULL,
  `check_out_date` date NOT NULL,
  `actual_check_in` datetime DEFAULT NULL,
  `actual_check_out` datetime DEFAULT NULL,
  `num_guests` int(11) NOT NULL DEFAULT 1,
  `booking_status` enum('pending','confirmed','checked-in','checked-out','completed','cancelled') NOT NULL DEFAULT 'pending',
  `total_amount` decimal(10,2) NOT NULL,
  `payment_status` enum('pending','partial','paid','refunded') NOT NULL DEFAULT 'pending',
  `payment_method` varchar(50) DEFAULT NULL,
  `special_requests` text DEFAULT NULL,
  `notes` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`booking_id`),
  UNIQUE KEY `booking_reference` (`booking_reference`),
  UNIQUE KEY `booking_number` (`booking_number`),
  KEY `user_id` (`user_id`),
  KEY `room_id` (`room_id`),
  KEY `idx_booking_status` (`booking_status`),
  KEY `idx_check_in_date` (`check_in_date`),
  KEY `idx_check_out_date` (`check_out_date`),
  KEY `idx_payment_status` (`payment_status`),
  KEY `idx_created_at` (`created_at`),
  KEY `idx_bookings_date_range` (`check_in_date`, `check_out_date`),
  KEY `idx_bookings_user_status` (`user_id`, `booking_status`),
  CONSTRAINT `bookings_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`user_id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `bookings_ibfk_2` FOREIGN KEY (`room_id`) REFERENCES `rooms` (`room_id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- TABLE STRUCTURE FOR `payments`
-- Purpose: Track all payment transactions
-- ============================================================================

CREATE TABLE `payments` (
  `payment_id` int(11) NOT NULL AUTO_INCREMENT,
  `booking_id` int(11) NOT NULL,
  `amount` decimal(10,2) NOT NULL,
  `payment_method` varchar(50) NOT NULL DEFAULT 'cash',
  `payment_status` varchar(20) NOT NULL DEFAULT 'completed',
  `payment_date` datetime NOT NULL,
  `payment_reference` varchar(100) DEFAULT NULL,
  `notes` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`payment_id`),
  KEY `booking_id` (`booking_id`),
  KEY `idx_payment_status` (`payment_status`),
  KEY `idx_payment_date` (`payment_date`),
  KEY `idx_payment_method` (`payment_method`),
  KEY `idx_payments_booking_status` (`booking_id`, `payment_status`),
  CONSTRAINT `payments_ibfk_1` FOREIGN KEY (`booking_id`) REFERENCES `bookings` (`booking_id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- TABLE STRUCTURE FOR `check_in_out`
-- Purpose: Track check-in and check-out events with staff information
-- ============================================================================

CREATE TABLE `check_in_out` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `booking_id` int(11) NOT NULL,
  `action` enum('check-in','check-out') NOT NULL,
  `action_date` datetime NOT NULL,
  `staff_user_id` int(11) DEFAULT NULL,
  `notes` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `booking_id` (`booking_id`),
  KEY `staff_user_id` (`staff_user_id`),
  KEY `idx_action` (`action`),
  KEY `idx_action_date` (`action_date`),
  CONSTRAINT `check_in_out_ibfk_1` FOREIGN KEY (`booking_id`) REFERENCES `bookings` (`booking_id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `check_in_out_ibfk_2` FOREIGN KEY (`staff_user_id`) REFERENCES `users` (`user_id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- TABLE STRUCTURE FOR `activity_logs`
-- Purpose: System audit trail and activity logging
-- ============================================================================

CREATE TABLE `activity_logs` (
  `log_id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) DEFAULT NULL,
  `action` varchar(50) NOT NULL,
  `description` text NOT NULL,
  `table_name` varchar(50) DEFAULT NULL,
  `record_id` int(11) DEFAULT NULL,
  `ip_address` varchar(45) DEFAULT NULL,
  `user_agent` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`log_id`),
  KEY `user_id` (`user_id`),
  KEY `idx_action` (`action`),
  KEY `idx_table_name` (`table_name`),
  KEY `idx_created_at` (`created_at`),
  KEY `idx_activity_logs_user_action` (`user_id`, `action`),
  CONSTRAINT `activity_logs_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`user_id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- SAMPLE DATA INSERTIONS
-- ============================================================================

-- Sample Users (password: password123)
INSERT INTO `users` (`user_id`, `username`, `email`, `password`, `first_name`, `last_name`, `phone`, `address`, `role`, `is_active`, `email_verified`, `last_login`, `failed_login_attempts`, `locked_until`) VALUES
(1, 'admin', 'admin@hotel.com', '$2y$10$8K1p/a8bf6.rnyzeAyafYOuiuS.05.a1LotyBFBq7zYTAog4nO9NK', 'Admin', 'System', '+62123456789', 'Hotel Main Office', 'admin', 1, 1, NOW(), 0, NULL),
(2, 'receptionist', 'receptionist@hotel.com', '$2y$10$8K1p/a8bf6.rnyzeAyafYOuiuS.05.a1LotyBFBq7zYTAog4nO9NK', 'Receptionist', 'Staff', '+62123456790', 'Hotel Front Desk', 'receptionist', 1, 1, NOW(), 0, NULL),
(3, 'guest', 'guest@email.com', '$2y$10$8K1p/a8bf6.rnyzeAyafYOuiuS.05.a1LotyBFBq7zYTAog4nO9NK', 'John', 'Doe', '+62123456791', 'Jakarta, Indonesia', 'guest', 1, 1, NULL, 0, NULL),
(4, 'demo', 'demo@hotel.com', '$2y$10$8K1p/a8bf6.rnyzeAyafYOuiuS.05.a1LotyBFBq7zYTAog4nO9NK', 'Demo', 'User', '+62123456792', 'Demo Address', 'guest', 1, 1, NULL, 0, NULL),
(5, 'receptionist2', 'receptionist2@hotel.com', '$2y$10$8K1p/a8bf6.rnyzeAyafYOuiuS.05.a1LotyBFBq7zYTAog4nO9NK', 'Sari', 'Dewi', '+62123456793', 'Jakarta', 'receptionist', 1, 1, NULL, 0, NULL);

-- Sample Room Types
INSERT INTO `room_types` (`type_id`, `type_name`, `description`, `base_price`, `max_guests`, `size_sqm`, `bed_type`, `amenities`, `image_url`, `is_active`) VALUES
(1, 'Standard Single', 'Comfortable single room with basic amenities', 150000.00, 1, 20, 'Single Bed', 'AC, TV, WiFi, Private Bathroom', '/assets/images/standard-single.jpg', 1),
(2, 'Standard Double', 'Spacious double room perfect for couples', 200000.00, 2, 25, 'Double Bed', 'AC, TV, WiFi, Private Bathroom, Mini Fridge', '/assets/images/standard-double.jpg', 1),
(3, 'Deluxe Twin', 'Luxury twin bed room with city view', 250000.00, 2, 30, 'Twin Beds', 'AC, TV, WiFi, Private Bathroom, Mini Fridge, City View', '/assets/images/deluxe-twin.jpg', 1),
(4, 'Family Suite', 'Large family room with separate living area', 350000.00, 4, 45, 'Double + Sofa Bed', 'AC, TV, WiFi, Private Bathroom, Mini Fridge, Living Area, Balcony', '/assets/images/family-suite.jpg', 1),
(5, 'Executive Suite', 'Premium suite with luxury amenities', 500000.00, 2, 60, 'King Size Bed', 'AC, TV, WiFi, Private Bathroom, Mini Bar, Jacuzzi, Ocean View, Work Desk', '/assets/images/executive-suite.jpg', 1),
(6, 'Presidential Suite', 'Ultimate luxury suite with premium services', 1000000.00, 6, 80, 'King + Queen', 'AC Central, Smart TV, WiFi Premium, 3 Bathrooms, Jacuzzi, Living Room, Full Kitchen, Butler Service', '/assets/images/presidential-suite.jpg', 1);

-- Sample Rooms
INSERT INTO `rooms` (`room_id`, `room_number`, `type_id`, `floor`, `status`, `price_per_night`, `description`, `last_cleaned`) VALUES
-- Floor 1 - Standard rooms
(1, '101', 1, 1, 'available', 150000.00, 'Standard Single Room - Ground Floor', NOW()),
(2, '102', 1, 1, 'available', 150000.00, 'Standard Single Room - Ground Floor', NOW()),
(3, '103', 2, 1, 'available', 200000.00, 'Standard Double Room - Ground Floor', NOW()),
(4, '104', 2, 1, 'occupied', 200000.00, 'Standard Double Room - Ground Floor', NOW()),
(5, '105', 2, 1, 'cleaning', 200000.00, 'Standard Double Room - Ground Floor', NOW()),
(6, '106', 1, 1, 'maintenance', 150000.00, 'Standard Single Room - Ground Floor', NOW()),
(7, '107', 2, 1, 'available', 200000.00, 'Standard Double Room - Ground Floor', NOW()),
(8, '108', 2, 1, 'available', 200000.00, 'Standard Double Room - Ground Floor', NOW()),

-- Floor 2 - Standard & Deluxe rooms
(9, '201', 3, 2, 'available', 250000.00, 'Deluxe Twin Room - Second Floor', NOW()),
(10, '202', 3, 2, 'available', 250000.00, 'Deluxe Twin Room - Second Floor', NOW()),
(11, '203', 4, 2, 'available', 350000.00, 'Family Suite - Second Floor', NOW()),
(12, '204', 2, 2, 'available', 200000.00, 'Standard Double Room - Second Floor', NOW()),
(13, '205', 3, 2, 'occupied', 250000.00, 'Deluxe Twin Room - Second Floor', NOW()),
(14, '206', 3, 2, 'available', 250000.00, 'Deluxe Twin Room - Second Floor', NOW()),
(15, '207', 4, 2, 'available', 350000.00, 'Family Suite - Second Floor', NOW()),
(16, '208', 3, 2, 'available', 250000.00, 'Deluxe Twin Room - Second Floor', NOW()),

-- Floor 3 - Premium rooms
(17, '301', 5, 3, 'available', 500000.00, 'Executive Suite - Third Floor', NOW()),
(18, '302', 5, 3, 'maintenance', 500000.00, 'Executive Suite - Third Floor', NOW()),
(19, '303', 4, 3, 'occupied', 350000.00, 'Family Suite - Third Floor', NOW()),
(20, '304', 5, 3, 'available', 500000.00, 'Executive Suite - Third Floor', NOW()),

-- Floor 4 - Presidential Suite
(21, '401', 6, 4, 'available', 1000000.00, 'Presidential Suite - Fourth Floor', NOW()),
(22, '402', 6, 4, 'available', 1000000.00, 'Presidential Suite - Fourth Floor', NOW());

-- Sample Bookings
INSERT INTO `bookings` (`booking_id`, `user_id`, `room_id`, `booking_reference`, `booking_number`, `check_in_date`, `check_out_date`, `actual_check_in`, `actual_check_out`, `num_guests`, `booking_status`, `total_amount`, `payment_status`, `payment_method`, `special_requests`, `notes`) VALUES
(1, 3, 4, 'HTL2019072600001', 'BK001', '2019-07-26', '2019-07-28', '2019-07-26 15:00:00', NULL, 2, 'checked-in', 400000.00, 'paid', 'cash', 'Late check-in requested', 'Guest checked in at 3 PM'),
(2, 4, 11, 'HTL2019072600002', 'BK002', '2019-07-27', '2019-07-30', NULL, NULL, 4, 'confirmed', 1050000.00, 'partial', 'credit_card', 'Extra towels', 'Family booking with children'),
(3, 3, 13, 'HTL2019072600003', 'BK003', '2019-07-28', '2019-07-29', NULL, NULL, 2, 'pending', 250000.00, 'pending', NULL, NULL, 'Waiting for confirmation'),
(4, 5, 19, 'HTL2019072600004', 'BK004', '2019-07-26', '2019-07-29', '2019-07-26 14:00:00', NULL, 3, 'checked-in', 1050000.00, 'paid', 'bank_transfer', 'Anniversary celebration', 'VIP guest - early check-in'),
(5, 4, 17, 'HTL2019072600005', 'BK005', '2019-07-30', '2019-08-02', NULL, NULL, 2, 'confirmed', 1500000.00, 'partial', 'credit_card', 'Business trip', 'Executive guest');

-- Sample Payments
INSERT INTO `payments` (`payment_id`, `booking_id`, `amount`, `payment_method`, `payment_status`, `payment_date`, `payment_reference`, `notes`) VALUES
(1, 1, 400000.00, 'cash', 'completed', '2019-07-26 15:30:00', 'CASH20190726001', 'Full payment at check-in'),
(2, 2, 525000.00, 'credit_card', 'completed', '2019-07-27 10:00:00', 'CC20190727001', 'Partial payment - 50% deposit'),
(3, 4, 1050000.00, 'bank_transfer', 'completed', '2019-07-26 12:00:00', 'TRF20190726001', 'Full payment via bank transfer'),
(4, 5, 750000.00, 'credit_card', 'completed', '2019-07-29 16:30:00', 'CC20190729001', 'Partial payment - 50% deposit');

-- Sample Check-in/Check-out Records
INSERT INTO `check_in_out` (`id`, `booking_id`, `action`, `action_date`, `staff_user_id`, `notes`) VALUES
(1, 1, 'check-in', '2019-07-26 15:00:00', 2, 'Guest checked in successfully'),
(2, 4, 'check-in', '2019-07-26 14:00:00', 5, 'VIP guest - early check-in allowed'),
(3, 2, 'check-in', '2019-07-27 14:30:00', 2, 'Family checked in - extra towels provided');

-- Sample Activity Logs
INSERT INTO `activity_logs` (`log_id`, `user_id`, `action`, `description`, `table_name`, `record_id`, `ip_address`, `user_agent`) VALUES
(1, 1, 'login', 'Admin user logged in successfully', 'users', 1, '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36'),
(2, 2, 'login', 'Receptionist user logged in successfully', 'users', 2, '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36'),
(3, 3, 'create', 'Created booking: HTL2019072600001', 'bookings', 1, '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36'),
(4, 2, 'checkin', 'Guest checked-in for booking ID: 1', 'bookings', 1, '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36'),
(5, 4, 'create', 'Created booking: HTL2019072600002', 'bookings', 2, '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36'),
(6, 5, 'checkin', 'VIP guest checked-in for booking ID: 4', 'bookings', 4, '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36'),
(7, 3, 'create', 'Created booking: HTL2019072600003', 'bookings', 3, '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36');

-- ============================================================================
-- VIEWS FOR REPORTING AND ANALYTICS
-- ============================================================================

-- View: Current Occupancy
CREATE OR REPLACE VIEW `current_occupancy` AS
SELECT 
    r.room_number,
    rt.type_name,
    b.booking_reference,
    CONCAT(u.first_name, ' ', u.last_name) as guest_name,
    b.check_in_date,
    b.check_out_date,
    b.booking_status,
    b.num_guests
FROM rooms r
JOIN room_types rt ON r.type_id = rt.type_id
LEFT JOIN bookings b ON r.room_id = b.room_id 
    AND b.booking_status IN ('checked-in', 'confirmed')
    AND CURDATE() BETWEEN b.check_in_date AND b.check_out_date
LEFT JOIN users u ON b.user_id = u.user_id
ORDER BY r.room_number;

-- View: Revenue Summary
CREATE OR REPLACE VIEW `revenue_summary` AS
SELECT 
    DATE(b.created_at) as booking_date,
    COUNT(b.booking_id) as total_bookings,
    SUM(b.total_amount) as total_revenue,
    AVG(b.total_amount) as avg_booking_value,
    COUNT(CASE WHEN b.booking_status = 'completed' THEN 1 END) as completed_bookings,
    COUNT(CASE WHEN b.booking_status = 'cancelled' THEN 1 END) as cancelled_bookings
FROM bookings b
WHERE b.created_at >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)
GROUP BY DATE(b.created_at)
ORDER BY booking_date DESC;

-- View: Room Utilization
CREATE OR REPLACE VIEW `room_utilization` AS
SELECT 
    rt.type_name,
    COUNT(r.room_id) as total_rooms,
    COUNT(CASE WHEN r.status = 'occupied' THEN 1 END) as occupied_rooms,
    COUNT(CASE WHEN r.status = 'available' THEN 1 END) as available_rooms,
    COUNT(CASE WHEN r.status = 'maintenance' THEN 1 END) as maintenance_rooms,
    COUNT(CASE WHEN r.status = 'cleaning' THEN 1 END) as cleaning_rooms,
    ROUND((COUNT(CASE WHEN r.status = 'occupied' THEN 1 END) / COUNT(r.room_id)) * 100, 2) as occupancy_rate
FROM rooms r
JOIN room_types rt ON r.type_id = rt.type_id
GROUP BY rt.type_id, rt.type_name
ORDER BY rt.type_name;

-- View: Booking Summary
CREATE OR REPLACE VIEW `booking_summary` AS
SELECT 
    b.booking_id,
    b.booking_reference,
    CONCAT(u.first_name, ' ', u.last_name) as guest_name,
    r.room_number,
    rt.type_name,
    b.check_in_date,
    b.check_out_date,
    b.num_guests,
    b.booking_status,
    b.total_amount,
    b.payment_status,
    DATEDIFF(b.check_out_date, b.check_in_date) as nights
FROM bookings b
JOIN users u ON b.user_id = u.user_id
JOIN rooms r ON b.room_id = r.room_id
JOIN room_types rt ON r.type_id = rt.type_id
ORDER BY b.created_at DESC;

-- ============================================================================
-- STORED PROCEDURES
-- ============================================================================

-- Procedure: Get Available Rooms
DELIMITER $$
CREATE PROCEDURE `GetAvailableRooms`(
    IN p_check_in DATE,
    IN p_check_out DATE,
    IN p_guests INT
)
BEGIN
    SELECT 
        r.room_id,
        r.room_number,
        rt.type_name,
        rt.description,
        COALESCE(r.price_per_night, rt.base_price) as price_per_night,
        rt.max_guests,
        rt.amenities,
        r.floor,
        rt.size_sqm,
        rt.bed_type
    FROM rooms r
    JOIN room_types rt ON r.type_id = rt.type_id
    WHERE r.status = 'available' 
        AND rt.is_active = 1
        AND rt.max_guests >= p_guests
        AND r.room_id NOT IN (
            SELECT b.room_id 
            FROM bookings b 
            WHERE b.booking_status IN ('confirmed', 'checked-in', 'pending')
                AND (
                    (b.check_in_date <= p_check_in AND b.check_out_date > p_check_in) OR
                    (b.check_in_date < p_check_out AND b.check_out_date >= p_check_out) OR
                    (b.check_in_date >= p_check_in AND b.check_out_date <= p_check_out)
                )
        )
    ORDER BY rt.type_name, r.room_number;
END$$

-- Procedure: Update Room Status
CREATE PROCEDURE `UpdateRoomStatus`(
    IN p_room_id INT,
    IN p_status VARCHAR(20),
    IN p_user_id INT
)
BEGIN
    DECLARE v_old_status VARCHAR(20);
    DECLARE v_room_number VARCHAR(10);
    
    -- Get current status and room number
    SELECT status, room_number INTO v_old_status, v_room_number
    FROM rooms WHERE room_id = p_room_id;
    
    -- Update room status
    UPDATE rooms 
    SET status = p_status, updated_at = NOW()
    WHERE room_id = p_room_id;
    
    -- Log the activity
    INSERT INTO activity_logs (user_id, action, description, table_name, record_id, created_at)
    VALUES (p_user_id, 'update', 
            CONCAT('Room ', v_room_number, ' status changed from ', v_old_status, ' to ', p_status),
            'rooms', p_room_id, NOW());
END$$

-- Procedure: Generate Booking Reference
CREATE PROCEDURE `GenerateBookingReference`(
    OUT p_booking_reference VARCHAR(20)
)
BEGIN
    DECLARE v_date_part VARCHAR(8);
    DECLARE v_sequence INT;
    
    -- Get date part (YYYYMMDD)
    SET v_date_part = DATE_FORMAT(CURDATE(), '%Y%m%d');
    
    -- Get next sequence number for today
    SELECT COALESCE(MAX(CAST(SUBSTRING(booking_reference, 12, 5) AS UNSIGNED)), 0) + 1
    INTO v_sequence
    FROM bookings 
    WHERE booking_reference LIKE CONCAT('HTL', v_date_part, '%');
    
    -- Generate booking reference
    SET p_booking_reference = CONCAT('HTL', v_date_part, LPAD(v_sequence, 5, '0'));
END$$

DELIMITER ;

-- ============================================================================
-- FINAL SETTINGS AND AUTO_INCREMENT
-- ============================================================================

-- Reset AUTO_INCREMENT values
ALTER TABLE `users` AUTO_INCREMENT = 6;
ALTER TABLE `room_types` AUTO_INCREMENT = 7;
ALTER TABLE `rooms` AUTO_INCREMENT = 23;
ALTER TABLE `bookings` AUTO_INCREMENT = 6;
ALTER TABLE `payments` AUTO_INCREMENT = 5;
ALTER TABLE `check_in_out` AUTO_INCREMENT = 4;
ALTER TABLE `activity_logs` AUTO_INCREMENT = 8;

COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;

-- ============================================================================
-- SCHEMA VERIFICATION QUERIES
-- ============================================================================

/*
-- Run these queries to verify schema integrity:

-- 1. Check all tables exist
SHOW TABLES;

-- 2. Verify foreign key constraints
SELECT 
    TABLE_NAME,
    COLUMN_NAME,
    CONSTRAINT_NAME,
    REFERENCED_TABLE_NAME,
    REFERENCED_COLUMN_NAME
FROM information_schema.KEY_COLUMN_USAGE
WHERE REFERENCED_TABLE_SCHEMA = 'hotel_reservation_db'
AND REFERENCED_TABLE_NAME IS NOT NULL;

-- 3. Check sample data
SELECT 'Users' as table_name, COUNT(*) as record_count FROM users
UNION ALL
SELECT 'Room Types', COUNT(*) FROM room_types
UNION ALL  
SELECT 'Rooms', COUNT(*) FROM rooms
UNION ALL
SELECT 'Bookings', COUNT(*) FROM bookings
UNION ALL
SELECT 'Payments', COUNT(*) FROM payments
UNION ALL
SELECT 'Check In/Out', COUNT(*) FROM check_in_out
UNION ALL
SELECT 'Activity Logs', COUNT(*) FROM activity_logs;

-- 4. Test views
SELECT * FROM current_occupancy;
SELECT * FROM revenue_summary LIMIT 5;
SELECT * FROM room_utilization;
SELECT * FROM booking_summary LIMIT 10;

-- 5. Test stored procedures
CALL GetAvailableRooms('2019-07-30', '2019-08-01', 2);
CALL GenerateBookingReference(@new_ref);
SELECT @new_ref as new_booking_reference;

-- 6. Verify data consistency
SELECT b.booking_reference, r.room_number, rt.type_name, u.first_name
FROM bookings b
JOIN rooms r ON b.room_id = r.room_id
JOIN room_types rt ON r.type_id = rt.type_id  
JOIN users u ON b.user_id = u.user_id
WHERE b.booking_status = 'checked-in';
*/

-- ============================================================================
-- END OF CONSOLIDATED SCHEMA
-- ============================================================================
