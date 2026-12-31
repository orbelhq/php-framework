CREATE TABLE users (
  id VARCHAR(255) PRIMARY KEY,
  email VARCHAR(254) NOT NULL,
  role VARCHAR(20) NOT NULL,
  is_suspended BOOLEAN NOT NULL,
  version BIGINT NOT NULL
);
CREATE UNIQUE INDEX email_taken ON users (email);
