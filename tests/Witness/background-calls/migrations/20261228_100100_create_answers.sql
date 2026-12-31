CREATE TABLE answers (
  id VARCHAR(36) PRIMARY KEY,
  call_id VARCHAR(36) NOT NULL,
  url VARCHAR(500) NOT NULL,
  bytes BIGINT NOT NULL,
  version BIGINT NOT NULL
);
CREATE INDEX answers_call ON answers (call_id);
