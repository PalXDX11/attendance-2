-- Run this once in phpMyAdmin's SQL tab against the application database.
-- Stores daily late/absent statuses used by the admin overview.

CREATE TABLE `daily_attendance_status` (
  `employee_id` INT(11) NOT NULL,
  `attendance_date` DATE NOT NULL,
  `status` ENUM('late','absent') NOT NULL,
  `marked_by` INT(11) DEFAULT NULL,
  `created_at` DATETIME NOT NULL,
  `updated_at` DATETIME NOT NULL,
  PRIMARY KEY (`employee_id`, `attendance_date`),
  KEY `attendance_date_status` (`attendance_date`, `status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
