CREATE TABLE phones (
  id VARCHAR(36) PRIMARY KEY,
  user_id VARCHAR(255) NOT NULL,
  device_id VARCHAR(255) NOT NULL UNIQUE,
  provider VARCHAR(100),
  version BIGINT NOT NULL
);
CREATE INDEX phones_user ON phones (user_id);
