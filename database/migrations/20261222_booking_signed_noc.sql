USE schedpro;

ALTER TABLE booking_files
  ADD COLUMN is_signed_noc TINYINT(1) NOT NULL DEFAULT 0 AFTER is_prebook_submission,
  ADD INDEX idx_booking_files_signed_noc (booking_id, is_signed_noc);
