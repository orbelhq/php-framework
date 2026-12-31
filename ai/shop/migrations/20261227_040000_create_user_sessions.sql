CREATE TABLE user_sessions (
  token_hash VARCHAR(64) PRIMARY KEY,
  id VARCHAR(36) NOT NULL UNIQUE,
  user_id VARCHAR(255) NOT NULL,
  method VARCHAR(34) NOT NULL,
  opened_by VARCHAR(255),
  device_name VARCHAR(100),
  created_at TIMESTAMPTZ(3) NOT NULL,
  expires_at TIMESTAMPTZ(3) NOT NULL
);
CREATE INDEX user_sessions_user ON user_sessions (user_id, created_at);
CREATE INDEX user_sessions_end ON user_sessions (expires_at);
