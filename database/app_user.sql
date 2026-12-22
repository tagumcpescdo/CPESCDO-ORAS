-- Replace the placeholder password with a unique, strong value before running.
-- Run this as a MySQL administrator after importing schema.sql.
CREATE USER 'schedpro_app'@'localhost' IDENTIFIED BY 'REPLACE_WITH_A_LONG_RANDOM_PASSWORD';
GRANT SELECT, INSERT, UPDATE, DELETE ON schedpro.* TO 'schedpro_app'@'localhost';
FLUSH PRIVILEGES;
