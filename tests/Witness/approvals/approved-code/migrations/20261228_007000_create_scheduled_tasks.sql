CREATE TABLE scheduled_tasks (
  name VARCHAR(255) PRIMARY KEY,
  recurrence VARCHAR(255) NOT NULL,
  next_at TIMESTAMPTZ(3) NOT NULL
);
