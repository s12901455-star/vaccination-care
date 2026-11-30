-- ============================================================
-- VAXCARE Migration v2 — Fully executable, safe, idempotent
-- Run AFTER: database.sql + migration.sql
-- Does NOT drop data. Safe to re-run on partially upgraded DBs.
-- ============================================================

SET NAMES utf8mb4;
SET @db := DATABASE();

CREATE TABLE IF NOT EXISTS `audit_logs` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` INT UNSIGNED DEFAULT NULL,
  `role` VARCHAR(20) DEFAULT NULL,
  `action` VARCHAR(80) NOT NULL,
  `target_type` VARCHAR(50) DEFAULT NULL,
  `target_id` INT UNSIGNED DEFAULT NULL,
  `old_value` TEXT DEFAULT NULL,
  `new_value` TEXT DEFAULT NULL,
  `ip_address` VARCHAR(45) DEFAULT NULL,
  `user_agent` VARCHAR(255) DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_audit_user` (`user_id`),
  KEY `idx_audit_action` (`action`),
  KEY `idx_audit_created` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `rate_limits` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `rate_key` VARCHAR(120) NOT NULL,
  `attempts` INT NOT NULL DEFAULT 1,
  `window_start` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `rate_key` (`rate_key`),
  KEY `idx_rate_window` (`window_start`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `password_resets` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` INT UNSIGNED NOT NULL,
  `token_hash` CHAR(64) NOT NULL,
  `expires_at` DATETIME NOT NULL,
  `used_at` DATETIME DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `token_hash` (`token_hash`),
  KEY `idx_pr_user` (`user_id`),
  KEY `idx_pr_expires` (`expires_at`),
  CONSTRAINT `fk_pr_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET @col := (SELECT COUNT(*) FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'vaccination_records' AND COLUMN_NAME = 'batch_id');
SET @sql := IF(@col = 0,
  'ALTER TABLE `vaccination_records` ADD COLUMN `batch_id` INT UNSIGNED DEFAULT NULL AFTER `hospital_id`, ADD KEY `idx_vr_batch` (`batch_id`)',
  'SELECT 1');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET @idx := (SELECT COUNT(*) FROM information_schema.STATISTICS
  WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'vaccination_records' AND INDEX_NAME = 'uniq_child_vaccine_dose');
SET @sql := IF(@idx = 0,
  'ALTER TABLE `vaccination_records` ADD UNIQUE KEY `uniq_child_vaccine_dose` (`child_id`, `vaccine_id`, `dose_number`)',
  'SELECT 1');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET @idx := (SELECT COUNT(*) FROM information_schema.STATISTICS
  WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'vaccination_records' AND INDEX_NAME = 'uniq_vr_appointment');
SET @sql := IF(@idx = 0,
  'ALTER TABLE `vaccination_records` ADD UNIQUE KEY `uniq_vr_appointment` (`appointment_id`)',
  'SELECT 1');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET @col := (SELECT COUNT(*) FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'vaccine_batches' AND COLUMN_NAME = 'manufacturer');
SET @sql := IF(@col = 0,
  'ALTER TABLE `vaccine_batches` ADD COLUMN `manufacturer` VARCHAR(120) DEFAULT NULL AFTER `batch_number`',
  'SELECT 1');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET @col := (SELECT COUNT(*) FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'vaccine_batches' AND COLUMN_NAME = 'received_date');
SET @sql := IF(@col = 0,
  'ALTER TABLE `vaccine_batches` ADD COLUMN `received_date` DATE DEFAULT NULL AFTER `expiry_date`',
  'SELECT 1');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET @col := (SELECT COUNT(*) FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'vaccine_batches' AND COLUMN_NAME = 'status');
SET @sql := IF(@col = 0,
  'ALTER TABLE `vaccine_batches` ADD COLUMN `status` ENUM(''available'',''low_stock'',''expired'',''out_of_stock'') NOT NULL DEFAULT ''available'' AFTER `quantity`',
  'SELECT 1');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET @col := (SELECT COUNT(*) FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'vaccine_schedules' AND COLUMN_NAME = 'is_active');
SET @sql := IF(@col = 0,
  'ALTER TABLE `vaccine_schedules` ADD COLUMN `is_active` TINYINT(1) NOT NULL DEFAULT 1 AFTER `notes`',
  'SELECT 1');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET @idx := (SELECT COUNT(*) FROM information_schema.STATISTICS
  WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'vaccine_schedules' AND INDEX_NAME = 'uniq_schedule_vaccine_dose');
SET @sql := IF(@idx = 0,
  'ALTER TABLE `vaccine_schedules` ADD UNIQUE KEY `uniq_schedule_vaccine_dose` (`vaccine_id`, `dose_number`)',
  'SELECT 1');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET @col := (SELECT COUNT(*) FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'billing_payments' AND COLUMN_NAME = 'recorded_by_user_id');
SET @sql := IF(@col = 0,
  'ALTER TABLE `billing_payments` ADD COLUMN `recorded_by_user_id` INT UNSIGNED DEFAULT NULL AFTER `reference`',
  'SELECT 1');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET @col := (SELECT COUNT(*) FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'doctors' AND COLUMN_NAME = 'status');
SET @sql := IF(@col = 0,
  'ALTER TABLE `doctors` ADD COLUMN `status` ENUM(''active'',''inactive'') NOT NULL DEFAULT ''active'' AFTER `full_name`',
  'SELECT 1');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET @idx := (SELECT COUNT(*) FROM information_schema.STATISTICS
  WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'appointments' AND INDEX_NAME = 'idx_appt_hospital_status_date');
SET @sql := IF(@idx = 0,
  'ALTER TABLE `appointments` ADD KEY `idx_appt_hospital_status_date` (`hospital_id`, `status`, `appointment_date`)',
  'SELECT 1');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET @idx := (SELECT COUNT(*) FROM information_schema.STATISTICS
  WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'notifications' AND INDEX_NAME = 'idx_notif_user_read');
SET @sql := IF(@idx = 0,
  'ALTER TABLE `notifications` ADD KEY `idx_notif_user_read` (`user_id`, `is_read`)',
  'SELECT 1');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

UPDATE `vaccine_batches`
SET `status` = CASE
  WHEN `expiry_date` < CURDATE() THEN 'expired'
  WHEN `quantity` <= 0 THEN 'out_of_stock'
  WHEN `quantity` <= 10 THEN 'low_stock'
  ELSE 'available'
END;
