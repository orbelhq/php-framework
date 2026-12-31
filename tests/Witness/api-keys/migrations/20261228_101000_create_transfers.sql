CREATE TABLE transfers (
  id VARCHAR(36) PRIMARY KEY,
  user_id VARCHAR(255) NOT NULL,
  amount BIGINT NOT NULL,
  version BIGINT NOT NULL
);
CREATE INDEX transfers_user ON transfers (user_id, id);
