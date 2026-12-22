INSERT INTO services (title, description, is_active)
SELECT 'Job Posting', 'Get assistance sharing job vacancies and connecting employers with potential applicants.', 1
WHERE NOT EXISTS (SELECT 1 FROM services WHERE title = 'Job Posting');
