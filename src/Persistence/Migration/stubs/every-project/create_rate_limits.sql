CREATE TABLE rate_limits (
  name VARCHAR(64) PRIMARY KEY,
  total BIGINT NOT NULL,
  ends_at TIMESTAMPTZ(3) NOT NULL
);
CREATE INDEX rate_limits_end ON rate_limits (ends_at);
