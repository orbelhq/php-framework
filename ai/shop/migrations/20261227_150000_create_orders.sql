CREATE TABLE orders (
  id VARCHAR(255) PRIMARY KEY,
  customer_id VARCHAR(255) NOT NULL,
  status VARCHAR(20) NOT NULL,
  total_amount BIGINT NOT NULL,
  total_currency VARCHAR(3) NOT NULL,
  placed_at TIMESTAMPTZ(3) NOT NULL,
  version BIGINT NOT NULL
);
CREATE INDEX orders_customer ON orders (customer_id, placed_at, id);
CREATE TABLE order_lines (
  order_id VARCHAR(255) NOT NULL,
  position BIGINT NOT NULL,
  product_id VARCHAR(255) NOT NULL,
  product VARCHAR(200) NOT NULL,
  quantity BIGINT NOT NULL,
  unit_price_amount BIGINT NOT NULL,
  unit_price_currency VARCHAR(3) NOT NULL,
  PRIMARY KEY (order_id, position),
  FOREIGN KEY (order_id) REFERENCES orders (id)
);
