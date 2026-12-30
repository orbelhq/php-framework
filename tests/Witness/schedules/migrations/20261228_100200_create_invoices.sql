CREATE TABLE invoices (
  id VARCHAR(36) PRIMARY KEY, is_blocked BOOLEAN NOT NULL, is_cancelled BOOLEAN NOT NULL,
  reminder_count BIGINT NOT NULL, version BIGINT NOT NULL
);
CREATE INDEX invoices_reminders ON invoices (reminder_count, id);
