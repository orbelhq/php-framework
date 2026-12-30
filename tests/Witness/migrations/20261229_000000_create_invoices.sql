CREATE TABLE invoices (
  id VARCHAR(36) PRIMARY KEY, is_paid BOOLEAN NOT NULL, version BIGINT NOT NULL
);
CREATE TABLE invoice_installments (
  id VARCHAR(36) PRIMARY KEY, invoice_id VARCHAR(36) NOT NULL, position BIGINT NOT NULL,
  amount BIGINT NOT NULL, paid_at TIMESTAMPTZ(3),
  FOREIGN KEY (invoice_id) REFERENCES invoices (id)
);
CREATE INDEX invoice_installments_invoice ON invoice_installments (invoice_id, position);
CREATE TABLE installment_reminders (
  id VARCHAR(36) PRIMARY KEY, installment_id VARCHAR(36) NOT NULL, version BIGINT NOT NULL,
  FOREIGN KEY (installment_id) REFERENCES invoice_installments (id)
);
