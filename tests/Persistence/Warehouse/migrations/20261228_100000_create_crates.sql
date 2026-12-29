CREATE TABLE crates (
  id VARCHAR(36) PRIMARY KEY, label VARCHAR(100) NOT NULL, label_search VARCHAR(255) NOT NULL,
  packed_at TIMESTAMPTZ(3) NOT NULL, price_amount BIGINT, price_currency VARCHAR(3),
  state VARCHAR(10) NOT NULL, is_fragile BOOLEAN NOT NULL, version BIGINT NOT NULL
);
CREATE UNIQUE INDEX crate_label_taken ON crates (label);
CREATE UNIQUE INDEX state_already_fragile ON crates ((CASE WHEN is_fragile = TRUE THEN state END));
CREATE TABLE crate_boxes (
  crate_id VARCHAR(36) NOT NULL REFERENCES crates (id), position BIGINT NOT NULL,
  id VARCHAR(36) NOT NULL, weight BIGINT NOT NULL, price_amount BIGINT, price_currency VARCHAR(3),
  PRIMARY KEY (crate_id, position)
);
