INSERT INTO services (title, description, is_active)
SELECT 'Special Recruitment Activity', 'Get guidance and information about special recruitment activities and employment opportunities.', 1
WHERE NOT EXISTS (SELECT 1 FROM services WHERE title = 'Special Recruitment Activity');

INSERT INTO services (title, description, is_active)
SELECT 'Local Recruitment Activity', 'Get guidance and information about local recruitment activities and employment opportunities.', 1
WHERE NOT EXISTS (SELECT 1 FROM services WHERE title = 'Local Recruitment Activity');
