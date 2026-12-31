CREATE TABLE signature_nonces (
  nonce_hash VARCHAR(64) PRIMARY KEY,
  ends_at TIMESTAMPTZ(3) NOT NULL
);
CREATE INDEX signature_nonces_end ON signature_nonces (ends_at);
