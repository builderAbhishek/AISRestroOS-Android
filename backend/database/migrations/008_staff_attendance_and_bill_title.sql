-- Migration 008: Customizable Bill/Invoice Title + Staff Daily Attendance & Salary Advances
-- Run this SQL in Hostinger phpMyAdmin on database u328317103_restro

ALTER TABLE `receipt_settings`
    ADD COLUMN IF NOT EXISTS `bill_title` VARCHAR(120) NULL DEFAULT 'TAX INVOICE / BILL' AFTER `header_text`;

CREATE TABLE IF NOT EXISTS `staff_attendance` (
    `id` VARCHAR(64) PRIMARY KEY,
    `restaurant_id` VARCHAR(64) NOT NULL,
    `staff_id` VARCHAR(64) NOT NULL,
    `attendance_date` DATE NOT NULL,
    `status` VARCHAR(20) NOT NULL DEFAULT 'PRESENT',
    `note` VARCHAR(255) NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY `uniq_staff_att_day` (`restaurant_id`, `staff_id`, `attendance_date`),
    INDEX `idx_staff_att_restro_date` (`restaurant_id`, `attendance_date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `staff_salary_advances` (
    `id` VARCHAR(64) PRIMARY KEY,
    `restaurant_id` VARCHAR(64) NOT NULL,
    `staff_id` VARCHAR(64) NOT NULL,
    `staff_name` VARCHAR(150) NOT NULL,
    `entry_date` DATE NOT NULL,
    `amount` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    `entry_type` VARCHAR(20) NOT NULL DEFAULT 'ADVANCE',
    `note` VARCHAR(255) NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_staff_adv_restro_date` (`restaurant_id`, `entry_date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
