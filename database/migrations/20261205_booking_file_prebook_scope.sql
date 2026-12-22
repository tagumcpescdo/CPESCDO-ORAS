USE schedpro;

ALTER TABLE booking_files
  ADD COLUMN is_prebook_submission TINYINT(1) NOT NULL DEFAULT 0 AFTER size_bytes,
  ADD INDEX idx_booking_files_prebook_docs (booking_id, is_prebook_submission);

UPDATE booking_files f
JOIN bookings b ON b.id = f.booking_id
SET f.is_prebook_submission = 1
WHERE b.approval_status = 'prebooked'
  AND b.prebook_submitted_at IS NOT NULL
  AND f.created_at >= b.prebook_submitted_at;
