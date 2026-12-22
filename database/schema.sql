CREATE DATABASE IF NOT EXISTS schedpro
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE schedpro;

CREATE TABLE IF NOT EXISTS schedules (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  title VARCHAR(150) NOT NULL,
  description TEXT NULL,
  type ENUM('important','meeting','event','holiday','other') NOT NULL DEFAULT 'meeting',
  schedule_date DATE NOT NULL,
  start_time TIME NOT NULL,
  end_time TIME NOT NULL,
  status ENUM('booked','available') NOT NULL DEFAULT 'booked',
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  INDEX idx_schedules_date (schedule_date)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS admins (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  username VARCHAR(254) NOT NULL,
  full_name VARCHAR(150) NOT NULL,
  password_hash VARCHAR(255) NOT NULL,
  role ENUM('superadmin','division_head') NOT NULL DEFAULT 'division_head',
  division ENUM('career','employment','training','planning') NULL,
  google_email VARCHAR(254) NULL,
  google_uid VARCHAR(128) NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_admins_username (username),
  UNIQUE KEY uq_admins_google_email (google_email),
  UNIQUE KEY uq_admins_google_uid (google_uid)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS login_attempts (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  actor_type ENUM('admin','client') NOT NULL DEFAULT 'admin',
  username VARCHAR(50) NOT NULL,
  ip VARCHAR(45) NOT NULL,
  failed_attempts SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  locked_until DATETIME NULL,
  last_attempt_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_login_attempt_actor_username_ip (actor_type, username, ip),
  INDEX idx_login_attempts_locked (locked_until)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS audit_logs (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  actor_type ENUM('admin','client','system') NOT NULL DEFAULT 'admin',
  admin_id INT UNSIGNED NULL,
  client_id BIGINT UNSIGNED NULL,
  action VARCHAR(50) NOT NULL,
  target_id BIGINT UNSIGNED NULL,
  ip VARCHAR(45) NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  INDEX idx_audit_logs_actor_date (actor_type, created_at),
  INDEX idx_audit_logs_admin_date (admin_id, created_at),
  CONSTRAINT fk_audit_logs_admin FOREIGN KEY (admin_id) REFERENCES admins(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS request_limits (
  bucket VARCHAR(50) NOT NULL,
  ip VARCHAR(45) NOT NULL,
  request_count INT UNSIGNED NOT NULL DEFAULT 0,
  window_started_at DATETIME NOT NULL,
  PRIMARY KEY (bucket, ip),
  INDEX idx_request_limits_window (window_started_at)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS schedule_day_locks (
  schedule_date DATE NOT NULL,
  PRIMARY KEY (schedule_date)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS clients (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  full_name VARCHAR(150) NOT NULL,
  email VARCHAR(254) NOT NULL,
  phone VARCHAR(30) NOT NULL,
  password_hash VARCHAR(255) NOT NULL,
  firebase_uid VARCHAR(128) NULL,
  email_verified_at TIMESTAMP NULL DEFAULT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_clients_email (email),
  UNIQUE KEY uq_clients_firebase_uid (firebase_uid)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS client_password_resets (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  client_id BIGINT UNSIGNED NOT NULL,
  token_hash VARCHAR(255) NOT NULL,
  attempts TINYINT UNSIGNED NOT NULL DEFAULT 0,
  expires_at DATETIME NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_client_password_resets_token (token_hash),
  INDEX idx_client_password_resets_client_expiry (client_id, expires_at),
  CONSTRAINT fk_client_password_resets_client FOREIGN KEY (client_id) REFERENCES clients(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS services (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  title VARCHAR(150) NOT NULL,
  description TEXT NOT NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  INDEX idx_services_active (is_active, title)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS meeting_types (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  name VARCHAR(80) NOT NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  PRIMARY KEY (id),
  UNIQUE KEY uq_meeting_types_name (name),
  INDEX idx_meeting_types_active (is_active, name)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS bookings (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  client_id BIGINT UNSIGNED NOT NULL,
  company_name VARCHAR(255) NULL,
  service_id INT UNSIGNED NOT NULL,
  meeting_type_id INT UNSIGNED NOT NULL,
  schedule_date DATE NOT NULL,
  start_time TIME NOT NULL,
  end_time TIME NOT NULL,
  purpose TEXT NOT NULL,
  approval_status ENUM('pending','prebooked','approved','rejected','cancelled') NOT NULL DEFAULT 'pending',
  reminder_email_sent_at TIMESTAMP NULL DEFAULT NULL,
  admin_remark TEXT NULL,
  prebook_requirements LONGTEXT NULL,
  prebook_payment_instructions TEXT NULL,
  prebook_confirmations LONGTEXT NULL,
  prebook_submitted_at TIMESTAMP NULL DEFAULT NULL,
  reviewed_by INT UNSIGNED NULL,
  reviewed_at TIMESTAMP NULL DEFAULT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  INDEX idx_bookings_date_status (schedule_date, approval_status),
  INDEX idx_bookings_reminder_due (schedule_date, approval_status, reminder_email_sent_at),
  INDEX idx_bookings_client_date (client_id, schedule_date, created_at),
  INDEX idx_bookings_service (service_id),
  INDEX idx_bookings_meeting_type (meeting_type_id),
  CONSTRAINT fk_bookings_client FOREIGN KEY (client_id) REFERENCES clients(id) ON DELETE CASCADE,
  CONSTRAINT fk_bookings_service FOREIGN KEY (service_id) REFERENCES services(id),
  CONSTRAINT fk_bookings_meeting_type FOREIGN KEY (meeting_type_id) REFERENCES meeting_types(id),
  CONSTRAINT fk_bookings_reviewer FOREIGN KEY (reviewed_by) REFERENCES admins(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS booking_files (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  booking_id BIGINT UNSIGNED NOT NULL,
  original_name VARCHAR(255) NOT NULL,
  stored_name CHAR(64) NOT NULL,
  mime_type VARCHAR(100) NOT NULL,
  size_bytes INT UNSIGNED NOT NULL,
  is_prebook_submission TINYINT(1) NOT NULL DEFAULT 0,
  is_signed_noc TINYINT(1) NOT NULL DEFAULT 0,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_booking_files_stored_name (stored_name),
  INDEX idx_booking_files_booking (booking_id),
  INDEX idx_booking_files_prebook_docs (booking_id, is_prebook_submission),
  INDEX idx_booking_files_signed_noc (booking_id, is_signed_noc),
  CONSTRAINT fk_booking_files_booking FOREIGN KEY (booking_id) REFERENCES bookings(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS booking_receipts (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  booking_id BIGINT UNSIGNED NOT NULL,
  uploaded_by INT UNSIGNED NULL,
  uploaded_by_client BIGINT UNSIGNED NULL,
  receipt_type ENUM('schedule','payment') NOT NULL DEFAULT 'schedule',
  original_name VARCHAR(255) NOT NULL,
  stored_name CHAR(64) NOT NULL,
  mime_type VARCHAR(100) NOT NULL,
  size_bytes INT UNSIGNED NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_booking_receipts_stored_name (stored_name),
  INDEX idx_booking_receipts_booking (booking_id),
  CONSTRAINT fk_booking_receipts_booking FOREIGN KEY (booking_id) REFERENCES bookings(id) ON DELETE CASCADE,
  CONSTRAINT fk_booking_receipts_admin FOREIGN KEY (uploaded_by) REFERENCES admins(id),
  CONSTRAINT fk_booking_receipts_client FOREIGN KEY (uploaded_by_client) REFERENCES clients(id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS service_booking_requirements (
  service_id INT UNSIGNED NOT NULL,
  requirements_json LONGTEXT NOT NULL,
  payment_instructions TEXT NOT NULL,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (service_id),
  CONSTRAINT fk_service_booking_requirements_service
    FOREIGN KEY (service_id) REFERENCES services(id) ON DELETE CASCADE
) ENGINE=InnoDB;

INSERT INTO service_booking_requirements (service_id, requirements_json, payment_instructions)
SELECT id, '[]', '' FROM services
WHERE NOT EXISTS (
  SELECT 1 FROM service_booking_requirements existing WHERE existing.service_id = services.id
);

CREATE TABLE IF NOT EXISTS notifications (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  recipient_type ENUM('admin','client') NOT NULL,
  recipient_id BIGINT UNSIGNED NOT NULL,
  type VARCHAR(50) NOT NULL,
  message VARCHAR(2300) NOT NULL,
  booking_id BIGINT UNSIGNED NULL,
  is_read TINYINT(1) NOT NULL DEFAULT 0,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  INDEX idx_notifications_recipient (recipient_type, recipient_id, is_read, created_at),
  CONSTRAINT fk_notifications_booking FOREIGN KEY (booking_id) REFERENCES bookings(id) ON DELETE SET NULL
) ENGINE=InnoDB;

INSERT INTO services (title, description, is_active)
SELECT 'Career guidance', 'Get support with career planning, job applications, and employment opportunities.', 1
WHERE NOT EXISTS (SELECT 1 FROM services WHERE title = 'Career guidance');
INSERT INTO services (title, description, is_active)
SELECT 'Employment assistance', 'Explore local job opportunities and receive help preparing your application.', 1
WHERE NOT EXISTS (SELECT 1 FROM services WHERE title = 'Employment assistance');
INSERT INTO services (title, description, is_active)
SELECT 'Skills and training', 'Learn about skills development, training programs, and related services.', 1
WHERE NOT EXISTS (SELECT 1 FROM services WHERE title = 'Skills and training');
INSERT INTO services (title, description, is_active)
SELECT 'Special Recruitment Activity', 'Get guidance and information about special recruitment activities and employment opportunities.', 1
WHERE NOT EXISTS (SELECT 1 FROM services WHERE title = 'Special Recruitment Activity');
INSERT INTO services (title, description, is_active)
SELECT 'Local Recruitment Activity', 'Get guidance and information about local recruitment activities and employment opportunities.', 1
WHERE NOT EXISTS (SELECT 1 FROM services WHERE title = 'Local Recruitment Activity');
INSERT INTO services (title, description, is_active)
SELECT 'Job Posting', 'Get assistance sharing job vacancies and connecting employers with potential applicants.', 0
WHERE NOT EXISTS (SELECT 1 FROM services WHERE title = 'Job Posting');

INSERT INTO meeting_types (name, is_active)
SELECT 'In-person', 1 WHERE NOT EXISTS (SELECT 1 FROM meeting_types WHERE name = 'In-person');
INSERT INTO meeting_types (name, is_active)
SELECT 'Online (video call)', 1 WHERE NOT EXISTS (SELECT 1 FROM meeting_types WHERE name = 'Online (video call)');
INSERT INTO meeting_types (name, is_active)
SELECT 'Phone call', 1 WHERE NOT EXISTS (SELECT 1 FROM meeting_types WHERE name = 'Phone call');

SET @sample_month := STR_TO_DATE(DATE_FORMAT(CURRENT_DATE, '%Y-%m-01'), '%Y-%m-%d');

INSERT INTO schedules
  (title, description, type, schedule_date, start_time, end_time, status)
VALUES
  ('Design kickoff', 'Project discovery and goals', 'important', DATE_ADD(@sample_month, INTERVAL 1 DAY), '09:00:00', '10:00:00', 'booked'),
  ('Product sync', NULL, 'meeting', DATE_ADD(@sample_month, INTERVAL 2 DAY), '10:00:00', '11:00:00', 'booked'),
  ('Open consultation', NULL, 'meeting', DATE_ADD(@sample_month, INTERVAL 2 DAY), '13:00:00', '14:00:00', 'available'),
  ('Team planning', 'Monthly planning session', 'event', DATE_ADD(@sample_month, INTERVAL 4 DAY), '09:30:00', '11:00:00', 'booked'),
  ('Open slot', NULL, 'meeting', DATE_ADD(@sample_month, INTERVAL 5 DAY), '13:00:00', '14:00:00', 'available'),
  ('Client review', NULL, 'important', DATE_ADD(@sample_month, INTERVAL 8 DAY), '10:00:00', '11:30:00', 'booked'),
  ('Open consultation', NULL, 'meeting', DATE_ADD(@sample_month, INTERVAL 9 DAY), '09:00:00', '10:00:00', 'available'),
  ('Workshop', 'Creative working session', 'event', DATE_ADD(@sample_month, INTERVAL 11 DAY), '13:00:00', '15:00:00', 'booked'),
  ('Open slot', NULL, 'meeting', DATE_ADD(@sample_month, INTERVAL 12 DAY), '10:00:00', '11:00:00', 'available'),
  ('Operations check-in', NULL, 'meeting', DATE_ADD(@sample_month, INTERVAL 15 DAY), '09:00:00', '10:00:00', 'booked'),
  ('Open consultation', NULL, 'meeting', DATE_ADD(@sample_month, INTERVAL 17 DAY), '13:00:00', '14:00:00', 'available'),
  ('Community event', 'Monthly community gathering', 'event', DATE_ADD(@sample_month, INTERVAL 19 DAY), '11:00:00', '12:30:00', 'booked'),
  ('Open slot', NULL, 'meeting', DATE_ADD(@sample_month, INTERVAL 23 DAY), '10:00:00', '11:00:00', 'available'),
  ('Wrap-up meeting', NULL, 'meeting', DATE_ADD(@sample_month, INTERVAL 27 DAY), '14:00:00', '15:00:00', 'booked');
