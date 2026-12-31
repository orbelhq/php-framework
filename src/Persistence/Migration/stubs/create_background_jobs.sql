CREATE TABLE background_jobs (
  id VARCHAR(36) PRIMARY KEY,
  event_id VARCHAR(36) NOT NULL,
  event VARCHAR(255) NOT NULL,
  action VARCHAR(255) NOT NULL,
  payload TEXT NOT NULL,
  trace VARCHAR(55) NOT NULL,
  domain VARCHAR(255) NOT NULL,
  aggregate VARCHAR(400),
  position BIGINT NOT NULL,
  occurred_at TIMESTAMPTZ(3) NOT NULL,
  available_at TIMESTAMPTZ(3),
  attempts BIGINT NOT NULL DEFAULT 0,
  failures BIGINT NOT NULL DEFAULT 0,
  unfinished_attempts BIGINT NOT NULL DEFAULT 0,
  first_attempt_at TIMESTAMPTZ(3),
  called_services TEXT
);
CREATE INDEX background_jobs_order ON background_jobs (aggregate, domain, position);
CREATE INDEX background_jobs_next ON background_jobs (action, event, available_at);
