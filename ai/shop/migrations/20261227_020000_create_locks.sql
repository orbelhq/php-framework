CREATE TABLE locks (
  name VARCHAR(100) PRIMARY KEY,
  owner VARCHAR(32) NOT NULL,
  ends_at TIMESTAMPTZ(3) NOT NULL
);
CREATE INDEX locks_end ON locks (ends_at);
