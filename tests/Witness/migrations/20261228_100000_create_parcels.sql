CREATE TABLE parcels (
  id VARCHAR(36) PRIMARY KEY, label VARCHAR(200) NOT NULL, label_search VARCHAR(255) NOT NULL,
  sending_tracking_number VARCHAR(10) NOT NULL, sending_sender VARCHAR(40) NOT NULL, sending_registered_at TIMESTAMPTZ(3) NOT NULL,
  handling_priority BIGINT NOT NULL, handling_grams BIGINT NOT NULL, handling_status VARCHAR(20) NOT NULL,
  insurance_amount BIGINT, insurance_currency VARCHAR(3), floor BIGINT, version BIGINT NOT NULL
);
