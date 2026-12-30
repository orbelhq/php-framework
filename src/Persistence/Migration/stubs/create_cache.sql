CREATE TABLE cache (
  name VARCHAR(100) PRIMARY KEY,
  content TEXT NOT NULL,
  ends_at TIMESTAMPTZ(3) NOT NULL
);
CREATE INDEX cache_end ON cache (ends_at);
