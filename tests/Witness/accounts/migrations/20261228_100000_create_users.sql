CREATE TABLE users (
  id VARCHAR(36) PRIMARY KEY, email VARCHAR(255) NOT NULL, password_hash VARCHAR(255) NOT NULL,
  role VARCHAR(20) NOT NULL, version BIGINT NOT NULL
);
CREATE UNIQUE INDEX email_already_used ON users (email);
