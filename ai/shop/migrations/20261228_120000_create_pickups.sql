CREATE TABLE pickups (
  id VARCHAR(255) PRIMARY KEY,
  order_id VARCHAR(255) NOT NULL,
  locker VARCHAR(10) NOT NULL,
  phone VARCHAR(16) NOT NULL,
  collected_at TIMESTAMPTZ(3),
  version BIGINT NOT NULL
);
CREATE UNIQUE INDEX locker_already_taken ON pickups ((CASE WHEN collected_at IS NULL THEN locker END));
