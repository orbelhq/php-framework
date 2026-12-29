CREATE UNIQUE INDEX sender_already_waits
  ON parcels ((CASE WHEN handling_status = 'open' THEN sending_sender END));
