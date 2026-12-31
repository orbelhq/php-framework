CREATE TABLE api_keys (
  key_hash VARCHAR(64) PRIMARY KEY,
  id VARCHAR(36) NOT NULL UNIQUE,
  user_id VARCHAR(255) NOT NULL,
  name VARCHAR(100) NOT NULL,
  created_at TIMESTAMPTZ(3) NOT NULL,
  expires_at TIMESTAMPTZ(3) NOT NULL,
  last_used_at TIMESTAMPTZ(3),
  signing_secret VARCHAR(255)
);
CREATE INDEX api_keys_user ON api_keys (user_id, created_at);
CREATE INDEX api_keys_end ON api_keys (expires_at);
