CREATE TABLE subscribers (
  id VARCHAR(255) PRIMARY KEY,
  url VARCHAR(2000) NOT NULL,
  secret_number BIGINT NOT NULL,
  is_active BOOLEAN NOT NULL,
  version BIGINT NOT NULL
);
