CREATE TABLE invoices (
  id VARCHAR(255) PRIMARY KEY,
  is_paid BOOLEAN NOT NULL,
  version BIGINT NOT NULL
);
CREATE TABLE invoice_installments (
  id VARCHAR(255) PRIMARY KEY,
  invoice_id VARCHAR(255) NOT NULL,
  position BIGINT NOT NULL,
  due_amount BIGINT NOT NULL,
  due_currency VARCHAR(3) NOT NULL,
  paid_at TIMESTAMPTZ(3),
  FOREIGN KEY (invoice_id) REFERENCES invoices (id)
);
CREATE INDEX invoice_installments_invoice ON invoice_installments (invoice_id, position);
