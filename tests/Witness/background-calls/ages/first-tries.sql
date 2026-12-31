UPDATE background_jobs SET first_attempt_at = first_attempt_at - INTERVAL '1 hour'
WHERE available_at IS NOT NULL AND attempts > 0 AND unfinished_attempts = 0;
