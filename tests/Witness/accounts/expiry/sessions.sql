UPDATE user_sessions SET expires_at = CURRENT_TIMESTAMP - INTERVAL '1 day';
