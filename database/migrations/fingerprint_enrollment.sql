-- Run this once in phpMyAdmin's SQL tab against the application database.
-- The ESP32 claims one queued request, enrolls the requested sensor slot,
-- then reports the result so the employee is linked only after success.

CREATE TABLE `fingerprint_enrollment_jobs` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `employee_id` INT(11) NOT NULL,
  `requested_by` INT(11) NOT NULL,
  `fingerprint_id` SMALLINT UNSIGNED NOT NULL,
  `status` ENUM('queued','enrolling','completed','failed') NOT NULL DEFAULT 'queued',
  `error_message` VARCHAR(255) DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `fingerprint_enrollment_status_created` (`status`, `created_at`),
  KEY `fingerprint_enrollment_employee_created` (`employee_id`, `created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
