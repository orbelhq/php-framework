CREATE TABLE pending_sign_ins (
  token_hash VARCHAR(64) PRIMARY KEY,
  user_id VARCHAR(255) NOT NULL,
  method VARCHAR(30) NOT NULL,
  device_name VARCHAR(100),
  new_password_hash VARCHAR(255),
  tries INTEGER NOT NULL,
  expires_at TIMESTAMPTZ(3) NOT NULL
);
CREATE INDEX pending_sign_ins_user ON pending_sign_ins (user_id);
CREATE INDEX pending_sign_ins_end ON pending_sign_ins (expires_at);
