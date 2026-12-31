CREATE TABLE badges (
  id VARCHAR(255) PRIMARY KEY,
  user_id VARCHAR(255) NOT NULL,
  code_hash VARCHAR(64) NOT NULL,
  version BIGINT NOT NULL
);
CREATE INDEX badges_code ON badges (code_hash);
