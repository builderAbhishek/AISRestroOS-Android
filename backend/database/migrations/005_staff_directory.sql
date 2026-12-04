-- ============================================================================
-- AISRestroOS Migration 005: Restaurant Staff Directory (Name, Mobile, Salary)
-- Run this SQL on your online MySQL database (u328317103_restro)
-- ============================================================================

CREATE TABLE IF NOT EXISTS `restaurant_staff_records` (
  `id` varchar(64) NOT NULL,
  `restaurant_id` varchar(64) NOT NULL,
  `branch_id` varchar(64) DEFAULT NULL,
  `name` varchar(160) NOT NULL,
  `mobile_number` varchar(30) NOT NULL,
  `designation` varchar(80) NOT NULL DEFAULT 'Staff',
  `monthly_salary` decimal(10,2) NOT NULL DEFAULT 0.00,
  `joining_date` date DEFAULT NULL,
  `address` varchar(255) DEFAULT NULL,
  `notes` text DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_staff_dir_restro` (`restaurant_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
