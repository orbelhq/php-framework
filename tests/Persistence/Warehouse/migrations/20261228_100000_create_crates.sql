CREATE TABLE crates (
  id VARCHAR(36) PRIMARY KEY, label VARCHAR(100) NOT NULL, label_search VARCHAR(255) NOT NULL,
  packed_at TIMESTAMPTZ(3) NOT NULL, price_amount BIGINT, price_currency VARCHAR(3),
  state VARCHAR(10) NOT NULL, is_fragile BOOLEAN NOT NULL, version BIGINT NOT NULL
);
CREATE UNIQUE INDEX crate_label_taken ON crates (label);
CREATE UNIQUE INDEX state_already_fragile ON crates ((CASE WHEN is_fragile = TRUE THEN state END));
CREATE TABLE crate_boxes (
  id VARCHAR(36) PRIMARY KEY, crate_id VARCHAR(36) NOT NULL, position BIGINT NOT NULL,
  weight BIGINT NOT NULL, price_amount BIGINT, price_currency VARCHAR(3),
  sealed_at TIMESTAMPTZ(3), is_full BOOLEAN NOT NULL, state VARCHAR(10) NOT NULL,
  FOREIGN KEY (crate_id) REFERENCES crates (id)
);
CREATE INDEX crate_boxes_crate ON crate_boxes (crate_id, position);
CREATE TABLE box_seals (
  box_id VARCHAR(36) PRIMARY KEY, FOREIGN KEY (box_id) REFERENCES crate_boxes (id)
);
CREATE TABLE tariffs (id VARCHAR(36) PRIMARY KEY, version BIGINT NOT NULL);
CREATE TABLE tariff_prices (
  tariff_id VARCHAR(36) NOT NULL, position BIGINT NOT NULL, amount BIGINT NOT NULL, currency VARCHAR(3) NOT NULL,
  PRIMARY KEY (tariff_id, position), FOREIGN KEY (tariff_id) REFERENCES tariffs (id)
);
