CREATE TABLE session_revocations (
  user_id VARCHAR(255) PRIMARY KEY,
  revoked_at TIMESTAMPTZ(3) NOT NULL
);
CREATE INDEX session_revocations_time ON session_revocations (revoked_at);
