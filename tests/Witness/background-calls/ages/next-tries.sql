UPDATE background_jobs SET available_at = CURRENT_TIMESTAMP
WHERE available_at IS NOT NULL AND attempts > 0 AND unfinished_attempts = 0;
