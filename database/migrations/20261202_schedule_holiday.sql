ALTER TABLE schedules
  MODIFY COLUMN type ENUM('important','meeting','event','holiday','other') NOT NULL DEFAULT 'meeting';
