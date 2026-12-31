CREATE TABLE products (
  id VARCHAR(255) PRIMARY KEY,
  name VARCHAR(200) NOT NULL,
  price_amount BIGINT NOT NULL,
  price_currency VARCHAR(3) NOT NULL,
  is_for_sale BOOLEAN NOT NULL,
  version BIGINT NOT NULL
);
