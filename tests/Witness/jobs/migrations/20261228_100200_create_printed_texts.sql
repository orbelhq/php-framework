CREATE TABLE printed_texts (
  id VARCHAR(36) PRIMARY KEY, page_id VARCHAR(36) NOT NULL, place BIGINT NOT NULL, text VARCHAR(200) NOT NULL,
  caller_id VARCHAR(255) NOT NULL, version BIGINT NOT NULL
);
CREATE INDEX printed_texts_page ON printed_texts (page_id, place);
