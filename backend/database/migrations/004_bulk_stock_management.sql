-- ============================================================================
-- AISRestroOS Migration 004: Bulk Store Stock & Staff Issue Tracking
-- Run this SQL on your online MySQL database (e.g. u328317103_restro)
-- ============================================================================

-- 1. Add purchase_scope ('DAILY_USE' or 'BULK_STOCK') & bulk_item_id to daily_purchases
ALTER TABLE `daily_purchases`
  ADD COLUMN `purchase_scope` VARCHAR(20) NOT NULL DEFAULT 'DAILY_USE' AFTER `expense_type`,
  ADD COLUMN `bulk_item_id` VARCHAR(64) NULL AFTER `purchase_scope`;

-- 2. Create bulk_stock_items table (Godown / Store Room Stock)
CREATE TABLE IF NOT EXISTS `bulk_stock_items` (
  `id` VARCHAR(64) NOT NULL,
  `restaurant_id` VARCHAR(64) NOT NULL,
  `branch_id` VARCHAR(64) NULL,
  `item_name` VARCHAR(160) NOT NULL,
  `category` VARCHAR(80) NOT NULL DEFAULT 'Bulk Store',
  `unit` VARCHAR(32) NOT NULL DEFAULT 'kg',
  `total_purchased_qty` DECIMAL(12,3) NOT NULL DEFAULT 0.000,
  `current_stock` DECIMAL(12,3) NOT NULL DEFAULT 0.000,
  `total_spent` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `avg_unit_cost` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `last_vendor_name` VARCHAR(160) NULL,
  `last_purchase_date` DATE NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  INDEX `idx_bulk_stock_restro_item` (`restaurant_id`, `item_name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3. Create bulk_stock_issues table (Daily Usage & Staff Issue Register)
CREATE TABLE IF NOT EXISTS `bulk_stock_issues` (
  `id` VARCHAR(64) NOT NULL,
  `restaurant_id` VARCHAR(64) NOT NULL,
  `branch_id` VARCHAR(64) NULL,
  `bulk_item_id` VARCHAR(64) NOT NULL,
  `item_name` VARCHAR(160) NOT NULL,
  `quantity` DECIMAL(12,3) NOT NULL,
  `unit` VARCHAR(32) NOT NULL DEFAULT 'kg',
  `unit_cost` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `total_cost` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `issued_to_name` VARCHAR(120) NOT NULL,
  `issued_to_user_id` BIGINT UNSIGNED NULL,
  `issue_date` DATE NOT NULL,
  `notes` TEXT NULL,
  `created_by_user_id` BIGINT UNSIGNED NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  INDEX `idx_bulk_issues_restro_date` (`restaurant_id`, `issue_date`),
  INDEX `idx_bulk_issues_item` (`bulk_item_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
