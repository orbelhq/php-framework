CREATE TABLE received_webhooks (
  webhook_hash VARCHAR(64) PRIMARY KEY,
  received_at TIMESTAMPTZ(3) NOT NULL
);
CREATE INDEX received_webhooks_received ON received_webhooks (received_at);
