-- Preserve the selected employee identity while retaining confirmed_with as a name snapshot.
ALTER TABLE pur_division_stock_review
  ADD COLUMN IF NOT EXISTS confirmed_employee_id BIGINT UNSIGNED NULL AFTER reviewed_by,
  ADD INDEX IF NOT EXISTS idx_division_stock_review_employee (confirmed_employee_id);
