INSERT INTO invoices (id, is_blocked, is_cancelled, reminder_count, version)
SELECT '00000000-0000-7000-8000-' || lpad(number::text, 12, '0'), FALSE, number > 1, 0, 1
FROM generate_series(1, 100010) AS number;
