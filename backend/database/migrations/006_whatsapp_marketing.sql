-- Migration 006: Meta WhatsApp Cloud API Bulk Marketing & Campaign Logs
-- Safe to run multiple times (CREATE TABLE IF NOT EXISTS)

CREATE TABLE IF NOT EXISTS `whatsapp_configs` (
    `id` VARCHAR(64) PRIMARY KEY,
    `restaurant_id` VARCHAR(64) NOT NULL,
    `phone_number_id` VARCHAR(100) NOT NULL,
    `waba_id` VARCHAR(100) NULL,
    `access_token` TEXT NOT NULL,
    `verify_token` VARCHAR(100) NULL,
    `default_country_code` VARCHAR(10) NOT NULL DEFAULT '91',
    `is_active` TINYINT(1) NOT NULL DEFAULT 1,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY `uniq_whatsapp_restaurant` (`restaurant_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `whatsapp_campaigns` (
    `id` VARCHAR(64) PRIMARY KEY,
    `restaurant_id` VARCHAR(64) NOT NULL,
    `campaign_name` VARCHAR(150) NOT NULL,
    `template_name` VARCHAR(150) NOT NULL,
    `language_code` VARCHAR(20) NOT NULL DEFAULT 'en',
    `offer_message` TEXT NOT NULL,
    `promo_code` VARCHAR(64) NULL,
    `audience_type` VARCHAR(40) NOT NULL DEFAULT 'ALL',
    `total_recipients` INT NOT NULL DEFAULT 0,
    `sent_count` INT NOT NULL DEFAULT 0,
    `failed_count` INT NOT NULL DEFAULT 0,
    `status` VARCHAR(30) NOT NULL DEFAULT 'PENDING',
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX `idx_wa_camp_restro` (`restaurant_id`, `created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `whatsapp_campaign_logs` (
    `id` VARCHAR(64) PRIMARY KEY,
    `campaign_id` VARCHAR(64) NOT NULL,
    `restaurant_id` VARCHAR(64) NOT NULL,
    `customer_name` VARCHAR(255) NULL,
    `mobile_number` VARCHAR(50) NOT NULL,
    `wa_message_id` VARCHAR(150) NULL,
    `status` VARCHAR(30) NOT NULL DEFAULT 'QUEUED',
    `error_message` TEXT NULL,
    `sent_at` TIMESTAMP NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_wa_log_campaign` (`campaign_id`, `status`),
    INDEX `idx_wa_log_msgid` (`wa_message_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
