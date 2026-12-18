-- Additive only: no inventory balances, lot states or existing rule thresholds change.
ALTER TABLE pos_upsell_rule
    ADD COLUMN IF NOT EXISTS coverage_days INT UNSIGNED NOT NULL DEFAULT 30 AFTER near_expiry_days;
