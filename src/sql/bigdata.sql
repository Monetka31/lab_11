-- Учебная нагрузка: этот скрипт следует запускать после 01–04.
BEGIN;
INSERT INTO employees (name, email, department)
SELECT 'Сотрудник ' || i, 'load-' || i || '@example.com',
       (ARRAY['it', 'sales', 'hr', 'finance'])[1 + i % 4]
FROM generate_series(1, 1000) AS g(i);

INSERT INTO workspaces (title, location, zone_id)
SELECT 'Тестовое место ' || i, 'Учебная зона', 1 + i % 3
FROM generate_series(1, 500) AS g(i);

WITH places AS (
    SELECT array_agg(id ORDER BY id) AS ids FROM workspaces WHERE title LIKE 'Тестовое место %'
), people AS (
    SELECT array_agg(id ORDER BY id) AS ids FROM employees WHERE email LIKE 'load-%'
)
INSERT INTO bookings (workspace_id, employee_id, booking_date, status, time_slot)
SELECT places.ids[1 + i % 500],
       people.ids[1 + ((i * 71 + i / 500) % 1000)],
       DATE '2027-01-01' + i / 500,
       (ARRAY['new', 'confirmed', 'cancelled', 'confirmed'])[1 + (i / 500 + i) % 4],
       (ARRAY['morning', 'afternoon', 'full_day'])[1 + i % 3]
FROM generate_series(0, 119999) AS g(i)
CROSS JOIN places CROSS JOIN people;
COMMIT;

ANALYZE bookings;
SELECT count(*) AS total_bookings FROM bookings;
