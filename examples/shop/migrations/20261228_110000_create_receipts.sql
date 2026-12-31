CREATE TABLE receipts (
  id VARCHAR(255) PRIMARY KEY,
  written_at TIMESTAMPTZ(3) NOT NULL,
  archived_at TIMESTAMPTZ(3),
  version BIGINT NOT NULL
);
