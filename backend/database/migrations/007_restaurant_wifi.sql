-- Migration 007: Restaurant Wi-Fi Credentials & QR Codes + Plan Limit
-- Run this SQL in Hostinger phpMyAdmin on database u328317103_restro

CREATE TABLE IF NOT EXISTS `restaurant_wifi_credentials` (
    `id` VARCHAR(64) PRIMARY KEY,
    `restaurant_id` VARCHAR(64) NOT NULL,
    `ssid` VARCHAR(150) NULL,
    `password` VARCHAR(255) NULL,
    `qr_image_url` VARCHAR(500) NULL,
    `is_active` TINYINT(1) NOT NULL DEFAULT 1,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX `idx_wifi_restro` (`restaurant_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Add max_wifi_credentials column to subscription_plans (controls how many Wi-Fi entries a plan allows)
ALTER TABLE `subscription_plans`
    ADD COLUMN IF NOT EXISTS `max_wifi_credentials` INT NOT NULL DEFAULT 1 AFTER `feature_flags`;
