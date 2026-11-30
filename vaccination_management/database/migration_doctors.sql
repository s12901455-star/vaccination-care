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
