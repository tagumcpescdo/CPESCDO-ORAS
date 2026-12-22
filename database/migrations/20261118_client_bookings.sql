USE schedpro;

ALTER TABLE login_attempts
  ADD COLUMN actor_type ENUM('admin','client') NOT NULL DEFAULT 'admin' AFTER id,
  MODIFY COLUMN username VARCHAR(254) NOT NULL,
  DROP INDEX uq_login_attempt_username_ip,
  ADD UNIQUE KEY uq_login_attempt_actor_username_ip (actor_type, username, ip);

ALTER TABLE audit_logs
  ADD COLUMN actor_type ENUM('admin','client','system') NOT NULL DEFAULT 'admin' AFTER id,
  ADD COLUMN client_id BIGINT UNSIGNED NULL AFTER admin_id,
  MODIFY COLUMN target_id BIGINT UNSIGNED NULL,
  ADD INDEX idx_audit_logs_actor_date (actor_type, created_at);

CREATE TABLE IF NOT EXISTS clients (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  full_name VARCHAR(150) NOT NULL,
  email VARCHAR(254) NOT NULL,
  phone VARCHAR(30) NOT NULL,
  password_hash VARCHAR(255) NOT NULL,
  email_verified_at TIMESTAMP NULL DEFAULT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_clients_email (email)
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
  service_id INT UNSIGNED NOT NULL,
  meeting_type_id INT UNSIGNED NOT NULL,
  schedule_date DATE NOT NULL,
  start_time TIME NOT NULL,
  end_time TIME NOT NULL,
  purpose TEXT NOT NULL,
  approval_status ENUM('pending','approved','rejected','cancelled') NOT NULL DEFAULT 'pending',
  admin_remark TEXT NULL,
  reviewed_by INT UNSIGNED NULL,
  reviewed_at TIMESTAMP NULL DEFAULT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  INDEX idx_bookings_date_status (schedule_date, approval_status),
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
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_booking_files_stored_name (stored_name),
  INDEX idx_booking_files_booking (booking_id),
  CONSTRAINT fk_booking_files_booking FOREIGN KEY (booking_id) REFERENCES bookings(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS notifications (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  recipient_type ENUM('admin','client') NOT NULL,
  recipient_id BIGINT UNSIGNED NOT NULL,
  type VARCHAR(50) NOT NULL,
  message VARCHAR(500) NOT NULL,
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

INSERT INTO meeting_types (name, is_active)
SELECT 'In-person', 1 WHERE NOT EXISTS (SELECT 1 FROM meeting_types WHERE name = 'In-person');
INSERT INTO meeting_types (name, is_active)
SELECT 'Online (video call)', 1 WHERE NOT EXISTS (SELECT 1 FROM meeting_types WHERE name = 'Online (video call)');
INSERT INTO meeting_types (name, is_active)
SELECT 'Phone call', 1 WHERE NOT EXISTS (SELECT 1 FROM meeting_types WHERE name = 'Phone call');
