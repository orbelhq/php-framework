CREATE TABLE parcel_lines (
  parcel_id VARCHAR(36) NOT NULL REFERENCES parcels (id), position BIGINT NOT NULL, item VARCHAR(200) NOT NULL, quantity BIGINT NOT NULL,
  PRIMARY KEY (parcel_id, position)
);
