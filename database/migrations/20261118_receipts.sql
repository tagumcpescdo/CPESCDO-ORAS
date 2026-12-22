USE schedpro;

ALTER TABLE notifications
  MODIFY COLUMN message VARCHAR(2300) NOT NULL;

CREATE TABLE IF NOT EXISTS booking_receipts (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  booking_id BIGINT UNSIGNED NOT NULL,
  uploaded_by INT UNSIGNED NOT NULL,
  original_name VARCHAR(255) NOT NULL,
  stored_name CHAR(64) NOT NULL,
  mime_type VARCHAR(100) NOT NULL,
  size_bytes INT UNSIGNED NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_booking_receipts_stored_name (stored_name),
  INDEX idx_booking_receipts_booking (booking_id),
  CONSTRAINT fk_booking_receipts_booking FOREIGN KEY (booking_id) REFERENCES bookings(id) ON DELETE CASCADE,
  CONSTRAINT fk_booking_receipts_admin FOREIGN KEY (uploaded_by) REFERENCES admins(id)
) ENGINE=InnoDB;
