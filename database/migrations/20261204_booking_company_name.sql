USE schedpro;

ALTER TABLE bookings
  ADD COLUMN company_name VARCHAR(255) NULL AFTER client_id;
