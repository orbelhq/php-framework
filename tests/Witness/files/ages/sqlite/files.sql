UPDATE file_batches SET close_at = strftime('%Y-%m-%d %H:%M:%f', close_at, '-23 hours');
