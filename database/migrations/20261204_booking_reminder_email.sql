USE schedpro;

ALTER TABLE bookings
  ADD COLUMN reminder_email_sent_at TIMESTAMP NULL DEFAULT NULL AFTER approval_status,
  ADD INDEX idx_bookings_reminder_due (schedule_date, approval_status, reminder_email_sent_at);
