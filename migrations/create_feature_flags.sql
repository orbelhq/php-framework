CREATE TABLE feature_flags (
  name VARCHAR(100) PRIMARY KEY,
  state VARCHAR(20) NOT NULL,
  changed_at TIMESTAMPTZ(3) NOT NULL
);
