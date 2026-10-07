-- Persist the operator's choice when a later inbound covers an older deficit.
-- Existing settlements retain the historical close-without-stock-consumption behavior.
ALTER TABLE inv_stock_deficit_settlement
  ADD COLUMN IF NOT EXISTS resolution_mode ENUM('CONSUME_INBOUND','CLOSE_ONLY') NOT NULL DEFAULT 'CLOSE_ONLY' AFTER qty_settled;
