CREATE TABLE idempotency_keys (
  key_hash VARCHAR(64) PRIMARY KEY,
  request_hash VARCHAR(64) NOT NULL,
  response TEXT NOT NULL,
  used_at TIMESTAMPTZ(3) NOT NULL
);
CREATE INDEX idempotency_keys_used ON idempotency_keys (used_at);
