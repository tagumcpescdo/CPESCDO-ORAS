USE schedpro;

ALTER TABLE bookings
  MODIFY COLUMN approval_status ENUM('pending','prebooked','approved','rejected','cancelled') NOT NULL DEFAULT 'pending',
  ADD COLUMN prebook_requirements LONGTEXT NULL AFTER admin_remark,
  ADD COLUMN prebook_payment_instructions TEXT NULL AFTER prebook_requirements,
  ADD COLUMN prebook_confirmations LONGTEXT NULL AFTER prebook_payment_instructions,
  ADD COLUMN prebook_submitted_at TIMESTAMP NULL DEFAULT NULL AFTER prebook_confirmations;

CREATE TABLE service_booking_requirements (
  service_id INT UNSIGNED NOT NULL,
  requirements_json LONGTEXT NOT NULL,
  payment_instructions TEXT NOT NULL,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (service_id),
  CONSTRAINT fk_service_booking_requirements_service
    FOREIGN KEY (service_id) REFERENCES services(id) ON DELETE CASCADE
) ENGINE=InnoDB;

INSERT INTO service_booking_requirements (service_id, requirements_json, payment_instructions)
SELECT id, '[]', '' FROM services;

ALTER TABLE booking_receipts
  MODIFY COLUMN uploaded_by INT UNSIGNED NULL,
  ADD COLUMN uploaded_by_client BIGINT UNSIGNED NULL AFTER uploaded_by,
  ADD COLUMN receipt_type ENUM('schedule','payment') NOT NULL DEFAULT 'schedule' AFTER uploaded_by_client,
  ADD CONSTRAINT fk_booking_receipts_client
    FOREIGN KEY (uploaded_by_client) REFERENCES clients(id);
