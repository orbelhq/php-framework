CREATE TABLE push_devices (
  session_hash VARCHAR(64) PRIMARY KEY,
  user_id VARCHAR(255) NOT NULL,
  device_id VARCHAR(255) NOT NULL,
  provider VARCHAR(255) NOT NULL,
  expires_at TIMESTAMPTZ(3) NOT NULL
);
CREATE INDEX push_devices_user ON push_devices (user_id);
CREATE INDEX push_devices_device ON push_devices (device_id);
CREATE INDEX push_devices_end ON push_devices (expires_at);
