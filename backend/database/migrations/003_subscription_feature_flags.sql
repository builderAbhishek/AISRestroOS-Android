-- Migration 003: Add structured feature_flags JSON column to subscription_plans
ALTER TABLE `subscription_plans`
  ADD COLUMN IF NOT EXISTS `feature_flags` TEXT NULL AFTER `features`;
