USE schedpro;

ALTER TABLE client_password_resets
  MODIFY COLUMN token_hash VARCHAR(255) NOT NULL,
  ADD COLUMN attempts TINYINT UNSIGNED NOT NULL DEFAULT 0 AFTER token_hash;
