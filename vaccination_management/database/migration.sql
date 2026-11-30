ALTER TABLE `users`
  MODIFY COLUMN `role` enum('admin','parent','hospital','doctor') NOT NULL;

CREATE TABLE `doctors` (
  `id` int(11) UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` int(11) UNSIGNED NOT NULL,
  `hospital_id` int(11) UNSIGNED NOT NULL,
  `full_name` varchar(120) NOT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `doctor_user` (`user_id`),
  KEY `doctor_hospital` (`hospital_id`),
  CONSTRAINT `fk_doctor_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_doctor_hospital` FOREIGN KEY (`hospital_id`) REFERENCES `hospitals` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE `appointments`
  ADD COLUMN `assigned_doctor_id` int(11) UNSIGNED DEFAULT NULL,
  ADD KEY `assigned_doctor_id` (`assigned_doctor_id`),
  ADD CONSTRAINT `fk_appt_doctor` FOREIGN KEY (`assigned_doctor_id`) REFERENCES `doctors` (`id`) ON DELETE SET NULL;

CREATE TABLE `doctor_decisions` (
  `id` int(11) UNSIGNED NOT NULL AUTO_INCREMENT,
  `appointment_id` int(11) UNSIGNED DEFAULT NULL,
  `hospital_id` int(11) UNSIGNED DEFAULT NULL,
  `doctor_id` int(11) UNSIGNED DEFAULT NULL,
  `booking_id` varchar(30) NOT NULL,
  `hospital_name` varchar(150) NOT NULL,
  `doctor_name` varchar(120) NOT NULL,
  `appointment_status` enum('pending','approved') NOT NULL,
  `decision` enum('approved','rejected') NOT NULL,
  `reason` text NOT NULL,
  `notes` text NOT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `decision_appointment` (`appointment_id`, `hospital_id`, `id`),
  KEY `decision_doctor` (`doctor_id`),
  KEY `decision_hospital` (`hospital_id`),
  CONSTRAINT `fk_decision_appointment` FOREIGN KEY (`appointment_id`) REFERENCES `appointments` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_decision_hospital` FOREIGN KEY (`hospital_id`) REFERENCES `hospitals` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_decision_doctor` FOREIGN KEY (`doctor_id`) REFERENCES `doctors` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE `appointments` ADD COLUMN `doctor_assigned_at` datetime(6) DEFAULT NULL;

ALTER TABLE `doctor_decisions` MODIFY COLUMN `created_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6);

UPDATE `appointments` a
SET a.`doctor_assigned_at` = GREATEST(CURRENT_TIMESTAMP(6), COALESCE(
  (SELECT DATE_ADD(MAX(dd.`created_at`), INTERVAL 1 MICROSECOND) FROM `doctor_decisions` dd WHERE dd.`appointment_id`=a.`id`),
  CURRENT_TIMESTAMP(6)))
WHERE a.`assigned_doctor_id` IS NOT NULL AND a.`doctor_assigned_at` IS NULL;

CREATE TABLE IF NOT EXISTS `billing_invoices` (
  `id` int(11) unsigned NOT NULL AUTO_INCREMENT,
  `invoice_number` varchar(40) NOT NULL,
  `appointment_id` int(11) unsigned NOT NULL,
  `hospital_id` int(11) unsigned NOT NULL,
  `parent_id` int(11) unsigned NOT NULL,
  `description` varchar(150) NOT NULL,
  `charge` decimal(12,2) NOT NULL,
  `discount` decimal(12,2) NOT NULL DEFAULT 0.00,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `billing_invoice_number` (`invoice_number`),
  UNIQUE KEY `billing_appointment` (`appointment_id`),
  KEY `billing_invoice_hospital` (`hospital_id`),
  KEY `billing_invoice_parent` (`parent_id`),
  CONSTRAINT `fk_billing_appointment` FOREIGN KEY (`appointment_id`) REFERENCES `appointments` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `fk_billing_hospital` FOREIGN KEY (`hospital_id`) REFERENCES `hospitals` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `fk_billing_parent` FOREIGN KEY (`parent_id`) REFERENCES `parents` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `billing_payments` (
  `id` int(11) unsigned NOT NULL AUTO_INCREMENT,
  `invoice_id` int(11) unsigned NOT NULL,
  `request_key` char(32) NOT NULL,
  `amount` decimal(12,2) NOT NULL,
  `method` varchar(30) NOT NULL,
  `reference` varchar(150) NOT NULL DEFAULT '',
  `recorded_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `billing_payment_request` (`request_key`),
  KEY `billing_payment_invoice` (`invoice_id`),
  CONSTRAINT `fk_billing_payment_invoice` FOREIGN KEY (`invoice_id`) REFERENCES `billing_invoices` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `vaccine_batches` (
  `id` int(11) unsigned NOT NULL AUTO_INCREMENT,
  `hospital_id` int(11) unsigned NOT NULL,
  `vaccine_id` int(11) unsigned NOT NULL,
  `batch_number` varchar(50) NOT NULL,
  `expiry_date` date NOT NULL,
  `quantity` int(11) NOT NULL DEFAULT 0,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `batch_hospital_vaccine_number` (`hospital_id`, `vaccine_id`, `batch_number`),
  KEY `batch_vaccine` (`vaccine_id`),
  CONSTRAINT `fk_batch_hospital` FOREIGN KEY (`hospital_id`) REFERENCES `hospitals` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_batch_vaccine` FOREIGN KEY (`vaccine_id`) REFERENCES `vaccines` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
