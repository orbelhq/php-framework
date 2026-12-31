CREATE TABLE stored_files (
  id VARCHAR(36) PRIMARY KEY,
  batch VARCHAR(36) NOT NULL,
  name VARCHAR(200) NOT NULL,
  type VARCHAR(100) NOT NULL,
  size BIGINT NOT NULL,
  state VARCHAR(10) NOT NULL,
  erase_at TIMESTAMPTZ(3)
);
CREATE INDEX stored_files_batch ON stored_files (batch);
CREATE INDEX stored_files_erase ON stored_files (erase_at);
CREATE TABLE file_batches (
  id VARCHAR(36) PRIMARY KEY,
  close_at TIMESTAMPTZ(3) NOT NULL
);
CREATE INDEX file_batches_close ON file_batches (close_at);
