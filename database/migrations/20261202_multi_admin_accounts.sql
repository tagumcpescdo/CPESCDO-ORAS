ALTER TABLE admins
  ADD COLUMN full_name VARCHAR(150) NOT NULL DEFAULT '' AFTER username,
  ADD COLUMN role ENUM('superadmin','division_head') NOT NULL DEFAULT 'division_head' AFTER password_hash,
  ADD COLUMN google_email VARCHAR(254) NULL AFTER role,
  ADD COLUMN google_uid VARCHAR(128) NULL AFTER google_email,
  ADD COLUMN is_active TINYINT(1) NOT NULL DEFAULT 1 AFTER google_uid,
  ADD UNIQUE KEY uq_admins_google_email (google_email),
  ADD UNIQUE KEY uq_admins_google_uid (google_uid);

UPDATE admins
SET full_name = username, role = 'superadmin';
