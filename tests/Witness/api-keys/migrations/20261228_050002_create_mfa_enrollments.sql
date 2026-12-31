CREATE TABLE mfa_enrollments (
  user_id VARCHAR(255) PRIMARY KEY,
  signed_in_at TIMESTAMPTZ(3),
  is_password_by_email BOOLEAN NOT NULL,
  code_hash VARCHAR(64),
  code_expires_at TIMESTAMPTZ(3)
);
