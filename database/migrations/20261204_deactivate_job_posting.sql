USE schedpro;

UPDATE services
SET is_active = 0
WHERE LOWER(TRIM(title)) = 'job posting';
