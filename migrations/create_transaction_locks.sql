CREATE TABLE transaction_locks (slot BIGINT PRIMARY KEY);
-- One line for each of the 1,024 slots that Database::lock() uses. MySQL counts to 1,000 at most.
INSERT INTO transaction_locks (slot)
  WITH RECURSIVE numbers (number) AS (SELECT 0 UNION ALL SELECT number + 1 FROM numbers WHERE number < 31)
  SELECT 32 * a.number + b.number FROM numbers a CROSS JOIN numbers b;
